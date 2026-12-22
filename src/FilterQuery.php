<?php

declare(strict_types=1);

namespace Drupal\testmode;

use Drupal\Core\Database\Connection;
use Drupal\Core\Database\Query\ConditionInterface;
use Drupal\Core\Database\Query\SelectInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Language\LanguageInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Applies filters to SQL queries.
 *
 * Filters apply to the main table of their entity type: the data table, or
 * the base table when there is none. An item stays when it matches all the
 * conditions of any filter.
 */
class FilterQuery {

  public function __construct(
    protected Connection $database,
    protected FieldPathResolver $resolver,
    protected FilterChecker $checker,
    protected EntityTypeManagerInterface $entityTypeManager,
    protected Testmode $testmode,
    #[Autowire(service: 'logger.channel.testmode')]
    protected LoggerInterface $logger,
  ) {
  }

  /**
   * Adds the filters of an entity type to a query that lists its items.
   *
   * The condition is top-level, so it is ANDed with every other condition of
   * the query, whatever the operator of its condition groups.
   *
   * @param \Drupal\Core\Database\Query\SelectInterface $query
   *   The query.
   * @param string $entity_type_id
   *   The entity type ID.
   * @param \Drupal\testmode\TestmodeFilterInterface[] $filters
   *   The filters of the entity type.
   *
   * @return bool
   *   TRUE when the condition was added. FALSE when there are no filters or
   *   the query does not select from the main table of the entity type.
   *
   * @throws \InvalidArgumentException
   *   When the entity type cannot be filtered.
   */
  public function alter(SelectInterface $query, string $entity_type_id, array $filters): bool {
    if ($filters === []) {
      return FALSE;
    }

    $alias = $this->tableAlias($query, $this->resolver->mainTable($entity_type_id));

    if ($alias === NULL) {
      return FALSE;
    }

    $query->condition($this->condition($query, $alias, $entity_type_id, $filters));

    return TRUE;
  }

  /**
   * Builds the condition that keeps the items that match any filter.
   *
   * A filter with errors matches no item, and a warning is logged.
   *
   * @param \Drupal\Core\Database\Query\SelectInterface $query
   *   The query that the condition is for.
   * @param string $alias
   *   The alias of the main table of the entity type in the query.
   * @param string $entity_type_id
   *   The entity type ID.
   * @param \Drupal\testmode\TestmodeFilterInterface[] $filters
   *   The filters.
   *
   * @return \Drupal\Core\Database\Query\ConditionInterface
   *   An OR group with 1 AND group per filter.
   */
  public function condition(SelectInterface $query, string $alias, string $entity_type_id, array $filters): ConditionInterface {
    $group = $query->orConditionGroup();
    $count = 0;

    foreach ($filters as $filter) {
      $errors = $this->checker->errors($filter);

      if ($errors !== []) {
        $this->logger->warning('The Testmode filter @label matches no item: @errors', ['@label' => $filter->label(), '@errors' => implode(' ', $errors)]);
        continue;
      }

      $group->condition($this->filterCondition($query, $alias, $entity_type_id, $filter));
      $count++;
    }

    // An empty condition group compiles to invalid SQL.
    if ($count === 0) {
      $group->where('1 = 0');
    }

    return $group;
  }

  /**
   * Gets the Search API item IDs of the entities that match any filter.
   *
   * Each translation is a separate item, so the conditions match each
   * translation as the SQL condition does.
   *
   * @param string $entity_type_id
   *   The entity type ID.
   * @param \Drupal\testmode\TestmodeFilterInterface[] $filters
   *   The filters of the entity type.
   *
   * @return string[]
   *   Item IDs in the format of the Search API entity datasource:
   *   'entity:<entity type ID>/<entity ID>:<langcode>', highest entity ID
   *   first. At most as many IDs as the Search API item limit.
   *
   * @throws \InvalidArgumentException
   *   When the entity type cannot be filtered.
   *
   * @see \Drupal\testmode\Testmode::getSearchApiMaxItems()
   */
  public function searchApiItemIds(string $entity_type_id, array $filters): array {
    $id_column = $this->resolver->idColumn($entity_type_id);
    $langcode_column = $this->resolver->langcodeColumn($entity_type_id);

    $query = $this->database->select($this->resolver->mainTable($entity_type_id), 'e');
    $query->addField('e', $id_column, 'id');
    $query->condition($this->condition($query, 'e', $entity_type_id, $filters));
    // Tests create their content last, so the highest IDs are kept when more
    // entities match than the limit.
    $query->orderBy('e.' . $id_column, 'DESC');
    $query->range(0, $this->testmode->getSearchApiMaxItems());

    if ($langcode_column !== NULL) {
      $query->addField('e', $langcode_column, 'langcode');
      $query->orderBy('e.' . $langcode_column);
    }

    $item_ids = [];
    foreach ($query->execute() ?? [] as $row) {
      // An entity without a langcode field has the 'not specified' language.
      $item_ids[] = sprintf('entity:%s/%s:%s', $entity_type_id, $row->id, $row->langcode ?? LanguageInterface::LANGCODE_NOT_SPECIFIED);
    }

    return $item_ids;
  }

  /**
   * Counts the entities that match a filter and gets the newest of them.
   *
   * @param \Drupal\testmode\TestmodeFilterInterface $filter
   *   The filter, saved or not.
   * @param int $limit
   *   The maximum number of labels.
   *
   * @return array{count: int, total: int, labels: string[]}
   *   The number of matching entities, the number of entities of the entity
   *   type and the labels of the matching entities, highest ID first.
   *
   * @throws \InvalidArgumentException
   *   When the filter has errors.
   */
  public function preview(TestmodeFilterInterface $filter, int $limit = 10): array {
    $errors = $this->checker->errors($filter);

    if ($errors !== []) {
      throw new \InvalidArgumentException(implode(' ', $errors));
    }

    $entity_type_id = $filter->getTargetEntityTypeId();
    $table = $this->resolver->mainTable($entity_type_id);
    $id_column = $this->resolver->idColumn($entity_type_id);

    $query = $this->database->select($table, 'e');
    $query->addField('e', $id_column, 'id');
    $query->distinct();
    $query->condition($this->filterCondition($query, 'e', $entity_type_id, $filter));

    $count = (int) $query->countQuery()->execute()?->fetchField();

    $total_query = $this->database->select($table, 'e');
    $total_query->addField('e', $id_column, 'id');
    $total_query->distinct();
    $total = (int) $total_query->countQuery()->execute()?->fetchField();

    $query->orderBy('e.' . $id_column, 'DESC');
    $query->range(0, $limit);
    $ids = $query->execute()?->fetchCol() ?? [];

    $entities = $this->entityTypeManager->getStorage($entity_type_id)->loadMultiple($ids);
    $labels = [];
    foreach ($ids as $id) {
      if (isset($entities[$id])) {
        $labels[] = (string) ($entities[$id]->label() ?? $id);
      }
    }

    return ['count' => $count, 'total' => $total, 'labels' => $labels];
  }

  /**
   * Builds the condition that keeps the items that match a filter.
   *
   * @param \Drupal\Core\Database\Query\SelectInterface $query
   *   The query that the condition is for.
   * @param string $alias
   *   The alias of the main table of the entity type in the query.
   * @param string $entity_type_id
   *   The entity type ID.
   * @param \Drupal\testmode\TestmodeFilterInterface $filter
   *   The filter, without errors.
   *
   * @return \Drupal\Core\Database\Query\ConditionInterface
   *   An AND group with 1 condition per filter condition.
   */
  protected function filterCondition(SelectInterface $query, string $alias, string $entity_type_id, TestmodeFilterInterface $filter): ConditionInterface {
    $group = $query->andConditionGroup();

    foreach ($filter->getConditions() as $condition) {
      $group->condition($this->rowCondition($query, $alias, $entity_type_id, $condition));
    }

    return $group;
  }

  /**
   * Builds the SQL condition of 1 filter condition.
   *
   * A column of the main table is matched on the alias of the main table.
   * Any other column is matched in an EXISTS subquery, so multi-value fields
   * and fields of referenced entities need no join in the outer query.
   *
   * @param \Drupal\Core\Database\Query\SelectInterface $query
   *   The query that the condition is for.
   * @param string $alias
   *   The alias of the main table of the entity type in the query.
   * @param string $entity_type_id
   *   The entity type ID.
   * @param array{field: string, operator: string, values: list<string>} $condition
   *   The filter condition.
   *
   * @return \Drupal\Core\Database\Query\ConditionInterface
   *   The condition.
   */
  protected function rowCondition(SelectInterface $query, string $alias, string $entity_type_id, array $condition): ConditionInterface {
    $columns = $this->resolver->resolve($entity_type_id, $condition['field']);
    $like = str_contains($condition['operator'], 'LIKE');
    $negative = in_array($condition['operator'], ['NOT LIKE', '!='], TRUE);

    if (count($columns) === 1 && $columns[0]->inMainTable) {
      $expression = $alias . '.' . $columns[0]->column;

      if (!$negative) {
        return $this->valueCondition($query, $expression, $like, $condition['values']);
      }

      $none = $query->andConditionGroup();
      if ($like) {
        foreach ($condition['values'] as $value) {
          $none->condition($expression, $value, 'NOT LIKE');
        }
      }
      else {
        $none->condition($expression, $condition['values'], 'NOT IN');
      }

      // An empty field matches no value.
      return $query->orConditionGroup()->isNull($expression)->condition($none);
    }

    $subquery = $this->subquery($alias, $entity_type_id, $columns, $like, $condition['values']);
    $group = $query->andConditionGroup();

    return $negative ? $group->notExists($subquery) : $group->exists($subquery);
  }

  /**
   * Builds a subquery that finds a value for the outer row.
   *
   * @param string $alias
   *   The alias of the main table of the entity type in the outer query.
   * @param string $entity_type_id
   *   The entity type ID.
   * @param non-empty-list<\Drupal\testmode\FieldColumn> $columns
   *   The columns of the field path.
   * @param bool $like
   *   TRUE to match the values as LIKE patterns.
   * @param string[] $values
   *   The values.
   *
   * @return \Drupal\Core\Database\Query\SelectInterface
   *   The subquery, which selects a row when the value of the outer row
   *   matches any value.
   */
  protected function subquery(string $alias, string $entity_type_id, array $columns, bool $like, array $values): SelectInterface {
    $outer_id = $this->field($alias, $this->resolver->idColumn($entity_type_id));
    $value = $columns[array_key_last($columns)];

    $subquery = $this->database->select($value->table, 'tm_value');
    $subquery->addExpression('1');
    $subquery->condition($this->valueCondition($subquery, 'tm_value.' . $value->column, $like, $values));

    if ($value->dedicated) {
      $subquery->condition('tm_value.deleted', 0);
    }

    if (count($columns) === 1) {
      $subquery->where($this->field('tm_value', $value->entityIdColumn) . ' = ' . $outer_id);

      $this->correlateLangcode($subquery, $alias, $entity_type_id, $value, 'tm_value');

      return $subquery;
    }

    $reference = $columns[0];

    if ($reference->inMainTable) {
      $subquery->where($this->field('tm_value', $value->entityIdColumn) . ' = ' . $this->field($alias, $reference->column));

      return $subquery;
    }

    $subquery->join($reference->table, 'tm_reference', $this->field('tm_reference', $reference->column) . ' = ' . $this->field('tm_value', $value->entityIdColumn));
    $subquery->where($this->field('tm_reference', $reference->entityIdColumn) . ' = ' . $outer_id);

    if ($reference->dedicated) {
      $subquery->condition('tm_reference.deleted', 0);
    }

    $this->correlateLangcode($subquery, $alias, $entity_type_id, $reference, 'tm_reference');

    return $subquery;
  }

  /**
   * Limits a subquery to the rows in the language of the outer row.
   *
   * A field that is untranslatable in a bundle holds 1 row per entity, in the
   * default language, so the rows of those bundles match every translation.
   *
   * @param \Drupal\Core\Database\Query\SelectInterface $subquery
   *   The subquery.
   * @param string $alias
   *   The alias of the main table of the entity type in the outer query.
   * @param string $entity_type_id
   *   The entity type ID.
   * @param \Drupal\testmode\FieldColumn $column
   *   The column in the subquery.
   * @param string $column_alias
   *   The alias of the table of the column in the subquery.
   */
  protected function correlateLangcode(SelectInterface $subquery, string $alias, string $entity_type_id, FieldColumn $column, string $column_alias): void {
    $outer_langcode_column = $this->resolver->langcodeColumn($entity_type_id);

    if ($column->langcodeColumn === NULL || $outer_langcode_column === NULL) {
      return;
    }

    $same_language = $this->field($column_alias, $column->langcodeColumn) . ' = ' . $this->field($alias, $outer_langcode_column);

    if ($column->untranslatableBundles === []) {
      $subquery->where($same_language);

      return;
    }

    $bundle_column = $this->resolver->bundleColumn($entity_type_id);

    // An entity type without a bundle column has 1 bundle, which keeps 1 value
    // for every translation.
    if ($bundle_column === NULL) {
      return;
    }

    $subquery->condition($subquery->orConditionGroup()->where($same_language)->condition($alias . '.' . $bundle_column, $column->untranslatableBundles, 'IN'));
  }

  /**
   * Builds the condition that a column matches any value.
   *
   * @param \Drupal\Core\Database\Query\SelectInterface $query
   *   The query that the condition is for.
   * @param string $expression
   *   The column, qualified with its table alias.
   * @param bool $like
   *   TRUE to match the values as LIKE patterns.
   * @param string[] $values
   *   The values.
   *
   * @return \Drupal\Core\Database\Query\ConditionInterface
   *   The condition.
   */
  protected function valueCondition(SelectInterface $query, string $expression, bool $like, array $values): ConditionInterface {
    if (!$like) {
      return $query->andConditionGroup()->condition($expression, $values, 'IN');
    }

    $group = $query->orConditionGroup();
    foreach ($values as $value) {
      $group->condition($expression, $value, 'LIKE');
    }

    return $group;
  }

  /**
   * Quotes a column qualified with its table alias, for a raw SQL snippet.
   *
   * @param string $alias
   *   The table alias.
   * @param string $column
   *   The column.
   *
   * @return string
   *   The quoted field.
   */
  protected function field(string $alias, string $column): string {
    return $this->database->escapeField($alias . '.' . $column);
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
