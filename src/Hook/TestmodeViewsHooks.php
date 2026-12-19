<?php

declare(strict_types=1);

namespace Drupal\testmode\Hook;

use Drupal\Core\Database\Query\AlterableInterface;
use Drupal\Core\Database\Query\SelectInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\search_api\Plugin\views\query\SearchApiQuery;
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
  ) {
  }

  /**
   * Implements hook_views_query_alter().
   */
  #[Hook('views_query_alter')]
  public function viewsQueryAlter(ViewExecutable $view, QueryPluginBase $query): void {
    // Don't alter any non-sql views queries.
    if (!$query instanceof Sql && !$query instanceof SearchApiQuery) {
      return;
    }

    // Add cache tag to all views.
    // Required to invalidate tags when enabling test mode for already cached
    // views.
    // Since this module is not for production environment, the views caching
    // may be reset more often, so using single views tag for all views is
    // sufficient.
    $view->element['#cache']['tags'][] = Testmode::CACHE_VIEWS;

    $filter = $this->viewFilter((string) $view->id());
    if ($filter === NULL) {
      return;
    }

    if ($query instanceof Sql) {
      // The built select and the clone that keys the Views results cache carry
      // these tags, so the condition from queryTestmodeFilterAlter() is part of
      // the results cache key.
      $query->addTag('testmode_filter');
      $query->addTag('testmode_filter_' . $filter['type']);

      return;
    }

    // Resolve which indexed field on this Search API index maps to the
    // entity's property (e.g. 'content_title' on the 'entity:node' datasource
    // with property path 'title'). The field ID is user-defined at index
    // creation time, so the only portable way to find it is to scan the index
    // field definitions.
    $field_id = NULL;
    foreach ($query->getIndex()->getFields() as $id => $field) {
      if ($field->getDatasourceId() === $filter['datasource_id'] && $field->getPropertyPath() === $filter['property_path']) {
        $field_id = $id;
        break;
      }
    }

    if ($field_id === NULL) {
      // The index does not track the entity's filterable property.
      // Without a field to match against, testmode cannot filter this view.
      return;
    }

    $condition_group = $query->createConditionGroup('OR');
    foreach ($filter['patterns'] as $pattern) {
      $condition_group->addCondition($field_id, $pattern, '=');
    }

    // Search API ANDs where group 0 with the view's filter groups, whatever
    // their operator.
    $query->addConditionGroup($condition_group);
  }

  /**
   * Implements hook_query_TAG_alter() for the 'testmode_filter' tag.
   */
  #[Hook('query_testmode_filter_alter')]
  public function queryTestmodeFilterAlter(AlterableInterface $query): void {
    if (!$query instanceof SelectInterface) {
      return;
    }

    foreach ($this->filters() as $type => $filter) {
      if (!$query->hasTag('testmode_filter_' . $type)) {
        continue;
      }

      $or = $query->orConditionGroup();
      foreach ($filter['patterns'] as $pattern) {
        $or->condition($filter['sql_table'] . '.' . $filter['property_path'], $pattern, 'LIKE');
      }

      // A top-level condition is ANDed with the view's filters, whatever the
      // operator between its filter groups.
      $query->condition($or);
    }
  }

  /**
   * Gets the pattern filters, keyed by the type of the listed entities.
   *
   * @return array<string, array{views: string[], datasource_id: string, property_path: string, sql_table: string, patterns: string[]}>
   *   The view list, the Search API datasource ID, the entity property path,
   *   the SQL table and the patterns of each type: 'node', 'term' and 'user'.
   */
  protected function filters(): array {
    return [
      'node' => [
        'views' => $this->testmode->getNodeViews(),
        'datasource_id' => 'entity:node',
        'property_path' => 'title',
        'sql_table' => 'node_field_data',
        'patterns' => $this->testmode->getNodePatterns(),
      ],
      'term' => [
        'views' => $this->testmode->getTermViews(),
        'datasource_id' => 'entity:taxonomy_term',
        'property_path' => 'name',
        'sql_table' => 'taxonomy_term_field_data',
        'patterns' => $this->testmode->getTermPatterns(),
      ],
      'user' => [
        'views' => $this->testmode->getUserViews(),
        'datasource_id' => 'entity:user',
        'property_path' => 'mail',
        'sql_table' => 'users_field_data',
        'patterns' => $this->testmode->getUserPatterns(),
      ],
    ];
  }

  /**
   * Gets the pattern filter for a view in test mode.
   *
   * @param string $view_id
   *   The machine name of the view.
   *
   * @return array{type: string, views: string[], datasource_id: string, property_path: string, sql_table: string, patterns: string[]}|null
   *   The filter of the first list that holds the view, with its type. NULL
   *   when test mode is off, no list holds the view or the list has no
   *   patterns.
   */
  protected function viewFilter(string $view_id): ?array {
    if (!$this->testmode->isTestMode()) {
      return NULL;
    }

    foreach ($this->filters() as $type => $filter) {
      if (!in_array($view_id, $filter['views'], TRUE)) {
        continue;
      }

      return $filter['patterns'] === [] ? NULL : ['type' => $type] + $filter;
    }

    return NULL;
  }

}
