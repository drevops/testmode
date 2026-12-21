<?php

declare(strict_types=1);

namespace Drupal\testmode\Hook;

use Drupal\Core\Database\Query\AlterableInterface;
use Drupal\Core\Database\Query\SelectInterface;
use Drupal\Core\Hook\Attribute\Hook;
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

  public function __construct(
    protected Testmode $testmode,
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

    // Tag every view, so toggling test mode or saving a filter or the settings
    // invalidates views that are already cached. The module is not for
    // production, so tags shared by all views are sufficient, although they
    // reset views caches more often.
    $view->element['#cache']['tags'] = array_merge($view->element['#cache']['tags'] ?? [], [Testmode::CACHE_VIEWS, 'config:testmode_filter_list', 'config:testmode.settings']);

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

    if (!$query->getIndex()->isValidDatasource($this->patternFilter->target($type)['datasource_id'])) {
      return;
    }

    // Search API has no LIKE operator, so the patterns select the matching
    // items in SQL first.
    $item_ids = $this->patternFilter->searchApiItemIds($type);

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

    foreach (array_keys($this->testmode->getFilters()) as $type) {
      if ($query->hasTag('testmode_filter_' . $type)) {
        $this->patternFilter->addCondition($query, $type);
      }
    }
  }

}
