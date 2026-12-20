<?php

declare(strict_types=1);

namespace Drupal\testmode\Hook;

use Drupal\Core\Database\Query\AlterableInterface;
use Drupal\Core\Database\Query\SelectInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\search_api\Plugin\views\query\SearchApiQuery;
use Drupal\testmode\PatternFilter;
use Drupal\testmode\Testmode;
use Drupal\views\Plugin\views\query\QueryPluginBase;
use Drupal\views\Plugin\views\query\Sql;
use Drupal\views\ViewExecutable;

/**
 * Filters the listed views by the configured patterns in test mode.
 */
class TestmodeViewsHooks {

  use StringTranslationTrait;

  public function __construct(
    protected PatternFilter $patternFilter,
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

    // Tag every view, so toggling test mode invalidates views that are already
    // cached. The module is not for production, so 1 tag shared by all views
    // is sufficient, although it resets views caches more often.
    $view->element['#cache']['tags'][] = Testmode::CACHE_VIEWS;

    $type = $this->patternFilter->viewType((string) $view->id());
    if ($type === NULL) {
      return;
    }

    if ($query instanceof Sql) {
      // Both the built select and the clone that keys the Views results cache
      // have these tags. The condition from queryTestmodeFilterAlter() is
      // therefore part of the results cache key.
      $query->addTag('testmode_filter');
      $query->addTag('testmode_filter_' . $type);

      return;
    }

    if (!$query->getIndex()->isValidDatasource(PatternFilter::TYPES[$type]['datasource_id'])) {
      return;
    }

    // Search API has no LIKE operator, so the patterns select the matching
    // items in SQL first.
    $item_ids = $this->patternFilter->searchApiItemIds($type);

    // An unfiltered listing would show the items that test mode hides, so the
    // listing shows no items instead.
    if ($item_ids === NULL) {
      $query->abort($this->t('The test mode patterns match more than @count items, so this listing shows no items. Narrow the patterns at the Testmode settings page.', ['@count' => PatternFilter::SEARCH_API_MAX_ITEMS]));

      return;
    }

    if ($item_ids === []) {
      $query->abort();

      return;
    }

    // Search API ANDs where group 0 with the view's filter groups, whatever
    // their operator.
    $query->addCondition('search_api_id', $item_ids, 'IN', 0);
  }

  /**
   * Implements hook_query_TAG_alter() for the 'testmode_filter' tag.
   */
  #[Hook('query_testmode_filter_alter')]
  public function queryTestmodeFilterAlter(AlterableInterface $query): void {
    if (!$query instanceof SelectInterface) {
      return;
    }

    foreach (array_keys(PatternFilter::TYPES) as $type) {
      if ($query->hasTag('testmode_filter_' . $type)) {
        $this->patternFilter->addCondition($query, $type);
      }
    }
  }

}
