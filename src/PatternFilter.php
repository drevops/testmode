<?php

declare(strict_types=1);

namespace Drupal\testmode;

use Drupal\Core\Database\Connection;
use Drupal\Core\Database\Query\ConditionInterface;
use Drupal\Core\Database\Query\SelectInterface;
use Drupal\Core\Entity\ContentEntityTypeInterface;
use Drupal\Core\Entity\EntityFieldManagerInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Entity\Sql\DefaultTableMapping;
use Drupal\Core\Entity\Sql\SqlEntityStorageInterface;
use Drupal\Core\Language\LanguageInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Applies the configured patterns of an entity type to queries.
 *
 * Patterns match 1 text column of the table that holds the entity's field
 * data, with LIKE. The column belongs to the label field of the entity type,
 * or to the configured field.
 */
class PatternFilter {

  /**
   * The column types that a LIKE condition can match.
   */
  protected const TEXT_COLUMN_TYPES = ['varchar', 'varchar_ascii', 'char', 'text'];

  public function __construct(
    protected Testmode $testmode,
    protected Connection $database,
    protected EntityTypeManagerInterface $entityTypeManager,
    protected EntityFieldManagerInterface $entityFieldManager,
    #[Autowire(service: 'logger.channel.testmode')]
    protected LoggerInterface $logger,
  ) {
  }

  /**
   * Gets the entity type of the view list that filters a view.
   *
   * A view of an entity type that cannot be filtered stays unfiltered, and a
   * warning is logged.
   *
   * @param string $view_id
   *   The machine name of the view.
   *
   * @return string|null
   *   The entity type ID of the first list that holds the view. NULL when test
   *   mode is off, no list holds the view, the list has no patterns or the
   *   entity type cannot be filtered.
   */
  public function viewType(string $view_id): ?string {
    if (!$this->testmode->isTestMode()) {
      return NULL;
    }

    foreach ($this->testmode->getEntityTypeIds() as $entity_type_id) {
      if (!in_array($view_id, $this->testmode->getViews($entity_type_id), TRUE)) {
        continue;
      }

      if ($this->testmode->getPatterns($entity_type_id) === []) {
        return NULL;
      }

      try {
        $this->target($entity_type_id);
      }
      catch (\InvalidArgumentException $exception) {
        $this->logger->warning('The view @view is not filtered: @reason', ['@view' => $view_id, '@reason' => $exception->getMessage()]);

        return NULL;
      }

      return $entity_type_id;
    }

    return NULL;
  }

  /**
   * Gets the table and columns that the patterns of an entity type match.
   *
   * @param string $entity_type_id
   *   The entity type ID.
   * @param string|null $field
   *   The field that the patterns match. Empty for the label field, NULL for
   *   the configured field.
   *
   * @return array{table: string, id: string, langcode: string|null, column: string, datasource_id: string}
   *   The table that holds the field data of the entity type, its ID column,
   *   its langcode column (NULL when the entity type has no langcode key), the
   *   column that the patterns match and the Search API datasource ID.
   *
   * @throws \InvalidArgumentException
   *   When the entity type is not a content entity type stored in SQL tables,
   *   or the field is not a single text value stored in its table.
   */
  public function target(string $entity_type_id, ?string $field = NULL): array {
    $entity_type = $this->entityTypeManager->getDefinition($entity_type_id, FALSE);

    if (!$entity_type instanceof ContentEntityTypeInterface) {
      throw new \InvalidArgumentException(sprintf('"%s" is not a content entity type.', $entity_type_id));
    }

    $storage = $this->entityTypeManager->getStorage($entity_type_id);
    $table_mapping = $storage instanceof SqlEntityStorageInterface ? $storage->getTableMapping() : NULL;

    if (!$table_mapping instanceof DefaultTableMapping) {
      throw new \InvalidArgumentException(sprintf('The entity type "%s" does not store its entities in SQL tables.', $entity_type_id));
    }

    $table = $table_mapping->getDataTable() ?? $table_mapping->getBaseTable();

    $field ??= $this->testmode->getField($entity_type_id);

    if ($field === '') {
      if (!$entity_type->hasKey('label')) {
        throw new \InvalidArgumentException(sprintf('The entity type "%s" has no label field, so it needs a field to match.', $entity_type_id));
      }

      $field = (string) $entity_type->getKey('label');
    }

    $definition = $this->entityFieldManager->getFieldStorageDefinitions($entity_type_id)[$field] ?? NULL;

    if ($definition === NULL) {
      throw new \InvalidArgumentException(sprintf('The entity type "%s" has no field "%s".', $entity_type_id, $field));
    }

    // A field outside the table of the entity data would need a join.
    if (!$table_mapping->allowsSharedTableStorage($definition) || !in_array($field, $table_mapping->getFieldNames($table), TRUE)) {
      throw new \InvalidArgumentException(sprintf('The field "%s" of the entity type "%s" is not stored in the "%s" table.', $field, $entity_type_id, $table));
    }

    $property = (string) $definition->getMainPropertyName();
    $column_type = $definition->getSchema()['columns'][$property]['type'] ?? NULL;

    if (!in_array($column_type, self::TEXT_COLUMN_TYPES, TRUE)) {
      throw new \InvalidArgumentException(sprintf('The field "%s" of the entity type "%s" does not hold text.', $field, $entity_type_id));
    }

    return [
      'table' => $table,
      'id' => (string) $entity_type->getKey('id'),
      'langcode' => $entity_type->hasKey('langcode') ? (string) $entity_type->getKey('langcode') : NULL,
      'column' => $table_mapping->getFieldColumnName($definition, $property),
      'datasource_id' => 'entity:' . $entity_type_id,
    ];
  }

  /**
   * Adds the patterns of an entity type to a query as a top-level condition.
   *
   * A top-level condition is ANDed with every other condition of the query,
   * whatever the operator of its condition groups.
   *
   * @param \Drupal\Core\Database\Query\SelectInterface $query
   *   The query to narrow.
   * @param string $entity_type_id
   *   The entity type ID.
   *
   * @return bool
   *   TRUE when the condition was added. FALSE when the entity type has no
   *   patterns or the query does not select from the table of its entity data.
   *
   * @throws \InvalidArgumentException
   *   When the entity type cannot be filtered.
   */
  public function addCondition(SelectInterface $query, string $entity_type_id): bool {
    $patterns = $this->testmode->getPatterns($entity_type_id);

    // An empty condition group compiles to invalid SQL.
    if ($patterns === []) {
      return FALSE;
    }

    $target = $this->target($entity_type_id);
    $alias = $this->tableAlias($query, $target['table']);

    if ($alias === NULL) {
      return FALSE;
    }

    $query->condition($this->likeGroup($query, $alias . '.' . $target['column'], $patterns));

    return TRUE;
  }

  /**
   * Gets the Search API item IDs of the entities that match the patterns.
   *
   * Each translation is a separate item, so the patterns match each
   * translation as the SQL condition does.
   *
   * @param string $entity_type_id
   *   The entity type ID.
   *
   * @return string[]
   *   Item IDs in the format of the Search API entity datasource:
   *   '<datasource ID>/<entity ID>:<langcode>', highest entity ID first. At
   *   most as many IDs as the Search API item limit. Empty when the entity
   *   type has no patterns or no entity matches.
   *
   * @throws \InvalidArgumentException
   *   When the entity type cannot be filtered.
   *
   * @see \Drupal\testmode\Testmode::getSearchApiMaxItems()
   */
  public function searchApiItemIds(string $entity_type_id): array {
    $patterns = $this->testmode->getPatterns($entity_type_id);

    if ($patterns === []) {
      return [];
    }

    $target = $this->target($entity_type_id);

    $query = $this->database->select($target['table'], 'e');
    $query->addField('e', $target['id'], 'id');
    $query->condition($this->likeGroup($query, 'e.' . $target['column'], $patterns));
    // Tests create their content last, so the highest IDs are kept when more
    // entities match than the limit.
    $query->orderBy('e.' . $target['id'], 'DESC');
    $query->range(0, $this->testmode->getSearchApiMaxItems());

    if ($target['langcode'] !== NULL) {
      $query->addField('e', $target['langcode'], 'langcode');
      $query->orderBy('e.' . $target['langcode']);
    }

    $item_ids = [];
    foreach ($query->execute() ?? [] as $row) {
      // An entity without a langcode field has the 'not specified' language.
      $item_ids[] = sprintf('%s/%s:%s', $target['datasource_id'], $row->id, $row->langcode ?? LanguageInterface::LANGCODE_NOT_SPECIFIED);
    }

    return $item_ids;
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
