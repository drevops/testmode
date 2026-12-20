<?php

declare(strict_types=1);

namespace Drupal\testmode;

use Drupal\Core\Database\Connection;
use Drupal\Core\Database\Query\ConditionInterface;
use Drupal\Core\Database\Query\SelectInterface;

/**
 * Applies the configured patterns of an entity type to queries.
 *
 * Each type is the key of a pair of view and pattern lists: 'node', 'term'
 * and 'user'. Patterns match 1 column of the entity data table with LIKE.
 */
class PatternFilter {

  /**
   * The entity data of each type.
   *
   * Each type holds the Search API datasource ID, the entity data table, its
   * ID column and the column that the patterns match.
   */
  public const TYPES = [
    'node' => [
      'datasource_id' => 'entity:node',
      'table' => 'node_field_data',
      'id' => 'nid',
      'column' => 'title',
    ],
    'term' => [
      'datasource_id' => 'entity:taxonomy_term',
      'table' => 'taxonomy_term_field_data',
      'id' => 'tid',
      'column' => 'name',
    ],
    'user' => [
      'datasource_id' => 'entity:user',
      'table' => 'users_field_data',
      'id' => 'uid',
      'column' => 'mail',
    ],
  ];

  public function __construct(
    protected Testmode $testmode,
    protected Connection $database,
  ) {
  }

  /**
   * Gets the type of the view list that filters a view.
   *
   * @param string $view_id
   *   The machine name of the view.
   *
   * @return string|null
   *   The type of the first list that holds the view. NULL when test mode is
   *   off, no list holds the view or the list has no patterns.
   */
  public function viewType(string $view_id): ?string {
    if (!$this->testmode->isTestMode()) {
      return NULL;
    }

    foreach (array_keys(self::TYPES) as $type) {
      if (!in_array($view_id, $this->views($type), TRUE)) {
        continue;
      }

      return $this->patterns($type) === [] ? NULL : $type;
    }

    return NULL;
  }

  /**
   * Gets the machine names of the views in the list of a type.
   *
   * @param string $type
   *   The type: 'node', 'term' or 'user'.
   *
   * @return string[]
   *   The view machine names.
   */
  public function views(string $type): array {
    return match ($type) {
      'node' => $this->testmode->getNodeViews(),
      'term' => $this->testmode->getTermViews(),
      'user' => $this->testmode->getUserViews(),
      default => throw new \InvalidArgumentException(sprintf('Unknown pattern filter type "%s".', $type)),
    };
  }

  /**
   * Gets the patterns of a type.
   *
   * @param string $type
   *   The type: 'node', 'term' or 'user'.
   *
   * @return string[]
   *   The patterns.
   */
  public function patterns(string $type): array {
    return match ($type) {
      'node' => $this->testmode->getNodePatterns(),
      'term' => $this->testmode->getTermPatterns(),
      'user' => $this->testmode->getUserPatterns(),
      default => throw new \InvalidArgumentException(sprintf('Unknown pattern filter type "%s".', $type)),
    };
  }

  /**
   * Adds the patterns of a type to a select query as a top-level condition.
   *
   * A top-level condition is ANDed with every other condition of the query,
   * whatever the operator of its condition groups.
   *
   * @param \Drupal\Core\Database\Query\SelectInterface $query
   *   The query to narrow.
   * @param string $type
   *   The type: 'node', 'term' or 'user'.
   *
   * @return bool
   *   TRUE when the condition was added. FALSE when the type has no patterns
   *   or the query does not select from the entity data table of the type.
   */
  public function addCondition(SelectInterface $query, string $type): bool {
    $patterns = $this->patterns($type);

    // An empty condition group compiles to invalid SQL.
    if ($patterns === []) {
      return FALSE;
    }

    $alias = $this->tableAlias($query, self::TYPES[$type]['table']);

    if ($alias === NULL) {
      return FALSE;
    }

    $query->condition($this->likeGroup($query, $alias . '.' . self::TYPES[$type]['column'], $patterns));

    return TRUE;
  }

  /**
   * Gets the Search API item IDs of the entities that match the patterns.
   *
   * Each translation is a separate item, so the patterns match each
   * translation as the SQL condition does.
   *
   * @param string $type
   *   The type: 'node', 'term' or 'user'.
   *
   * @return string[]|null
   *   Item IDs in the format of the Search API entity datasource:
   *   '<datasource ID>/<entity ID>:<langcode>'. Empty when the type has no
   *   patterns or no entity matches. NULL when more items match than the
   *   Search API item limit allows. All IDs are sent to the Search API backend
   *   in 1 IN condition, and some backends limit the number of values in a
   *   condition.
   *
   * @see \Drupal\testmode\Testmode::getSearchApiMaxItems()
   */
  public function searchApiItemIds(string $type): ?array {
    $patterns = $this->patterns($type);

    if ($patterns === []) {
      return [];
    }

    $definition = self::TYPES[$type];

    $query = $this->database->select($definition['table'], 'e');
    $query->addField('e', $definition['id'], 'id');
    $query->addField('e', 'langcode', 'langcode');
    $query->condition($this->likeGroup($query, 'e.' . $definition['column'], $patterns));
    $query->orderBy('e.' . $definition['id']);
    $query->orderBy('e.langcode');
    $limit = $this->testmode->getSearchApiMaxItems();
    // Fetch 1 row more than the limit to detect when more items match than
    // the limit allows. PHP_INT_MAX + 1 overflows to a float, and no more rows
    // than PHP_INT_MAX can match, so that limit fetches no extra row.
    $query->range(0, $limit === PHP_INT_MAX ? $limit : $limit + 1);

    $item_ids = [];
    foreach ($query->execute() ?? [] as $row) {
      $item_ids[] = sprintf('%s/%s:%s', $definition['datasource_id'], $row->id, $row->langcode);
    }

    return count($item_ids) > $limit ? NULL : $item_ids;
  }

  /**
   * Builds an OR group of LIKE conditions on a column.
   *
   * @param \Drupal\Core\Database\Query\SelectInterface $query
   *   The query that the group is for.
   * @param string $column
   *   The column, qualified with its table alias.
   * @param string[] $patterns
   *   The patterns, in SQL LIKE format.
   *
   * @return \Drupal\Core\Database\Query\ConditionInterface
   *   The condition group.
   */
  protected function likeGroup(SelectInterface $query, string $column, array $patterns): ConditionInterface {
    $group = $query->orConditionGroup();

    foreach ($patterns as $pattern) {
      $group->condition($column, $pattern, 'LIKE');
    }

    return $group;
  }

  /**
   * Finds the alias of a table in a select query.
   *
   * @param \Drupal\Core\Database\Query\SelectInterface $query
   *   The query.
   * @param string $table
   *   The table name.
   *
   * @return string|null
   *   The alias that equals the table name, otherwise the first alias of the
   *   table. NULL when the query does not select from the table.
   */
  protected function tableAlias(SelectInterface $query, string $table): ?string {
    $aliases = [];

    foreach ($query->getTables() as $alias => $info) {
      if (($info['table'] ?? NULL) === $table) {
        $aliases[] = (string) $alias;
      }
    }

    if (in_array($table, $aliases, TRUE)) {
      return $table;
    }

    return $aliases[0] ?? NULL;
  }

}
