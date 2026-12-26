<?php

declare(strict_types=1);

namespace Drupal\testmode\Hook;

use Drupal\Core\Database\Query\AlterableInterface;
use Drupal\Core\Database\Query\SelectInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\search_api\Plugin\views\query\SearchApiQuery;
use Drupal\testmode\ConditionOperators;
use Drupal\testmode\FieldPathResolver;
use Drupal\testmode\FilterListings;
use Drupal\testmode\FilterQuery;
use Drupal\testmode\ModeCacheGuard;
use Drupal\testmode\Testmode;
use Drupal\views\Plugin\views\query\QueryPluginBase;
use Drupal\views\Plugin\views\query\Sql;
use Drupal\views\ViewExecutable;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Filters views by the Testmode filters that apply to them in test mode.
 */
class TestmodeViewsHooks {

  /**
   * The prefix of the query tag that names a filter to apply.
   */
  public const FILTER_TAG_PREFIX = 'testmode_filter__';

  public function __construct(
    protected Testmode $testmode,
    protected FieldPathResolver $resolver,
    protected FilterListings $listings,
    protected FilterQuery $filterQuery,
    protected ModeCacheGuard $cacheGuard,
    #[Autowire(service: 'logger.channel.testmode')]
    protected LoggerInterface $logger,
  ) {
  }

  /**
   * Implements hook_views_query_alter().
   */
  #[Hook('views_query_alter')]
  public function viewsQueryAlter(ViewExecutable $view, QueryPluginBase $query): void {
    if (!$query instanceof Sql && !$query instanceof SearchApiQuery) {
      return;
    }

    // Tag every view, so toggling test mode or saving a filter or the settings
    // invalidates views that are already cached. The module is not for
    // production, so tags shared by all views are sufficient, although they
    // reset views caches more often.
    $view->element['#cache']['tags'] = array_merge($view->element['#cache']['tags'] ?? [], [Testmode::CACHE_VIEWS, 'config:testmode_filter_list', 'config:testmode.settings']);

    if (!$this->cacheGuard->protect()) {
      $view->element['#cache']['max-age'] = 0;
    }

    if (!$this->testmode->isTestMode()) {
      return;
    }

    $view_id = (string) $view->id();

    if ($query instanceof Sql) {
      $entity_type_id = $this->resolver->entityTypeOfTable((string) $view->storage->get('base_table'));
      $filters = $entity_type_id === NULL ? [] : $this->listings->filtersForView($view_id, $entity_type_id);

      if ($filters === []) {
        return;
      }

      $this->limitCaching($view, $filters);

      // Both the built select and the clone that keys the Views results cache
      // have these tags. The condition from queryTestmodeFilterAlter() is
      // therefore part of the results cache key.
      $query->addTag('testmode_filter');
      foreach (array_keys($filters) as $id) {
        $query->addTag(self::FILTER_TAG_PREFIX . $id);
      }

      return;
    }

    $this->alterSearchApiQuery($view, $query);
  }

  /**
   * Implements hook_query_TAG_alter() for the 'testmode_filter' tag.
   */
  #[Hook('query_testmode_filter_alter')]
  public function queryTestmodeFilterAlter(AlterableInterface $query): void {
    if (!$query instanceof SelectInterface) {
      return;
    }

    $filters = array_filter($this->testmode->getFilters(), static fn(string $id): bool => $query->hasTag(self::FILTER_TAG_PREFIX . $id), ARRAY_FILTER_USE_KEY);
    $filter = reset($filters);

    if ($filter === FALSE) {
      return;
    }

    try {
      $this->filterQuery->alter($query, $filter->getTargetEntityTypeId(), $filters);
    }
    catch (\InvalidArgumentException $exception) {
      $this->logger->warning('A view is not filtered: @reason', ['@reason' => $exception->getMessage()]);
    }
  }

  /**
   * Limits a Search API view to the items that match its filters.
   *
   * Search API has no LIKE operator, so the filters select the matching items
   * in SQL first. Items of datasources without a filter stay.
   *
   * @param \Drupal\views\ViewExecutable $view
   *   The view.
   * @param \Drupal\search_api\Plugin\views\query\SearchApiQuery $query
   *   The query of the view.
   */
  protected function alterSearchApiQuery(ViewExecutable $view, SearchApiQuery $query): void {
    $view_id = (string) $view->id();
    $datasource_ids = $query->getIndex()->getDatasourceIds();
    $filtered = [];
    $item_ids = [];

    foreach ($datasource_ids as $datasource_id) {
      if (!str_starts_with($datasource_id, 'entity:')) {
        continue;
      }

      $entity_type_id = substr($datasource_id, strlen('entity:'));
      $filters = $this->listings->filtersForView($view_id, $entity_type_id);

      if ($filters === []) {
        continue;
      }

      $this->limitCaching($view, $filters);

      try {
        array_push($item_ids, ...$this->filterQuery->searchApiItemIds($entity_type_id, $filters));
        $filtered[] = $datasource_id;
      }
      catch (\InvalidArgumentException $exception) {
        $this->logger->warning('The view @view is not filtered: @reason', ['@view' => $view_id, '@reason' => $exception->getMessage()]);
      }
    }

    if ($filtered === []) {
      return;
    }

    $unfiltered = array_values(array_diff($datasource_ids, $filtered));

    if ($unfiltered === [] && $item_ids === []) {
      $query->abort();

      return;
    }

    // Search API ANDs where group 0 with the view's filter groups, whatever
    // their operator.
    if ($unfiltered === []) {
      $query->addCondition('search_api_id', $item_ids, 'IN', 0);

      return;
    }

    $group = $query->createConditionGroup('OR');
    $group->addCondition('search_api_datasource', $unfiltered, 'IN');

    if ($item_ids !== []) {
      $group->addCondition('search_api_id', $item_ids, 'IN');
    }

    $query->addConditionGroup($group, 0);
  }

  /**
   * Stops the render caching of a view whose filters compare relative times.
   *
   * A relative time, such as '-1 hour', moves with every request, so a cached
   * render would keep items that have aged out.
   *
   * @param \Drupal\views\ViewExecutable $view
   *   The view.
   * @param \Drupal\testmode\TestmodeFilterInterface[] $filters
   *   The filters that apply to the view.
   */
  protected function limitCaching(ViewExecutable $view, array $filters): void {
    foreach ($filters as $filter) {
      foreach ($filter->getConditions() as $condition) {
        if (in_array($condition['operator'], ConditionOperators::RELATIVE_TIME, TRUE)) {
          $view->element['#cache']['max-age'] = 0;

          return;
        }
      }
    }
  }

}
