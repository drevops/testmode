<?php

declare(strict_types=1);

namespace Drupal\testmode;

use Drupal\Core\Database\Connection;
use Drupal\Core\Database\Query\ConditionInterface;
use Drupal\Core\Database\Query\SelectInterface;
use Drupal\Core\Entity\ContentEntityTypeInterface;
use Drupal\Core\Entity\EntityFieldManagerInterface;
use Drupal\Core\Entity\EntityTypeInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Entity\Sql\DefaultTableMapping;
use Drupal\Core\Entity\Sql\SqlEntityStorageInterface;
use Drupal\Core\Field\FieldStorageDefinitionInterface;
use Drupal\Core\Language\LanguageInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Applies the patterns of the Testmode filters to queries.
 *
 * Patterns match text columns of the table that holds the entity's field
 * data, with LIKE. The columns belong to the label field of the entity type,
 * or to the fields of its filter.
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
   * Gets the entity type of the filter that applies to a view.
   *
   * A view of an entity type that cannot be filtered stays unfiltered, and a
   * warning is logged.
   *
   * @param string $view_id
   *   The machine name of the view.
   *
   * @return string|null
   *   The entity type ID of the first filter that applies to the view. NULL
   *   when test mode is off, no filter applies to the view, the filter has no
   *   patterns or its entity type cannot be filtered.
   */
  public function viewType(string $view_id): ?string {
    if (!$this->testmode->isTestMode()) {
      return NULL;
    }

    foreach ($this->testmode->getFilters() as $entity_type_id => $filter) {
      if (!$filter->appliesToView($view_id)) {
        continue;
      }

      if ($filter->getPatterns() === []) {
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
   * Gets the entity types that a filter can apply to.
   *
   * @return array<string, \Drupal\Core\Entity\ContentEntityTypeInterface>
   *   The content entity types stored in SQL tables, keyed by ID and sorted
   *   by label.
   */
  public function filterableEntityTypes(): array {
    $entity_types = array_filter(
      $this->entityTypeManager->getDefinitions(),
      static fn(EntityTypeInterface $entity_type): bool => $entity_type instanceof ContentEntityTypeInterface && is_subclass_of($entity_type->getStorageClass(), SqlEntityStorageInterface::class),
    );

    uasort($entity_types, static fn(ContentEntityTypeInterface $a, ContentEntityTypeInterface $b): int => strnatcasecmp((string) $a->getLabel(), (string) $b->getLabel()));

    return $entity_types;
  }

  /**
   * Gets the fields of an entity type that the patterns can match.
   *
   * @param string $entity_type_id
   *   The entity type ID.
   *
   * @return array<string, string>
   *   Field labels, keyed by field name and sorted by name. A field qualifies
   *   when it holds a single text value in the table of the entity data.
   *
   * @throws \InvalidArgumentException
   *   When the entity type is not a content entity type stored in SQL tables.
   */
  public function matchableFields(string $entity_type_id): array {
    [, $table_mapping, $table] = $this->storage($entity_type_id);

    $fields = [];
    foreach ($this->entityFieldManager->getFieldStorageDefinitions($entity_type_id) as $field_name => $definition) {
      if ($this->unmatchableReason($definition, $table_mapping, $table) === NULL) {
        $fields[(string) $field_name] = (string) $definition->getLabel();
      }
    }

    ksort($fields);

    return $fields;
  }

  /**
   * Resolves field names and wildcards to the fields that the patterns match.
   *
   * @param string $entity_type_id
   *   The entity type ID.
   * @param string[] $fields
   *   Field names or wildcards with '*'. Empty for the label field.
   *
   * @return string[]
   *   The field names, without duplicates.
   *
   * @throws \InvalidArgumentException
   *   When the entity type cannot be filtered, a field cannot be matched or a
   *   wildcard matches no field.
   */
  public function resolveFields(string $entity_type_id, array $fields): array {
    [$entity_type, $table_mapping, $table] = $this->storage($entity_type_id);

    if ($fields === []) {
      if (!$entity_type->hasKey('label')) {
        throw new \InvalidArgumentException(sprintf('The entity type "%s" has no label field, so it needs a field to match.', $entity_type_id));
      }

      $fields = [(string) $entity_type->getKey('label')];
    }

    $definitions = $this->entityFieldManager->getFieldStorageDefinitions($entity_type_id);
    $resolved = [];

    foreach ($fields as $field) {
      if (str_contains($field, '*')) {
        $matches = array_values(array_filter(array_keys($this->matchableFields($entity_type_id)), static fn(string $name): bool => Testmode::matchWildcard($field, $name)));

        if ($matches === []) {
          throw new \InvalidArgumentException(sprintf('The wildcard "%s" matches no field of the entity type "%s" that the patterns can match.', $field, $entity_type_id));
        }

        array_push($resolved, ...$matches);
        continue;
      }

      $definition = $definitions[$field] ?? NULL;

      if ($definition === NULL) {
        throw new \InvalidArgumentException(sprintf('The entity type "%s" has no field "%s".', $entity_type_id, $field));
      }

      $reason = $this->unmatchableReason($definition, $table_mapping, $table);

      if ($reason !== NULL) {
        throw new \InvalidArgumentException(sprintf($reason, $field, $entity_type_id, $table));
      }

      $resolved[] = $field;
    }

    return array_values(array_unique($resolved));
  }

  /**
   * Gets the table and columns that the patterns of an entity type match.
   *
   * @param string $entity_type_id
   *   The entity type ID.
   * @param string[]|null $fields
   *   Field names or wildcards. Empty for the label field, NULL for the fields
   *   of the filter of the entity type.
   *
   * @return array{table: string, id: string, langcode: string|null, columns: string[], datasource_id: string}
   *   The table that holds the field data of the entity type, its ID column,
   *   its langcode column (NULL when the entity type has no langcode key), the
   *   columns that the patterns match and the Search API datasource ID.
   *
   * @throws \InvalidArgumentException
   *   When the entity type is not a content entity type stored in SQL tables,
   *   or a field cannot be matched.
   */
  public function target(string $entity_type_id, ?array $fields = NULL): array {
    [$entity_type, $table_mapping, $table] = $this->storage($entity_type_id);

    $fields ??= $this->testmode->getFilter($entity_type_id)?->getFields() ?? [];
    $definitions = $this->entityFieldManager->getFieldStorageDefinitions($entity_type_id);

    $columns = [];
    foreach ($this->resolveFields($entity_type_id, $fields) as $field) {
      $definition = $definitions[$field];
      $columns[] = $table_mapping->getFieldColumnName($definition, (string) $definition->getMainPropertyName());
    }

    return [
      'table' => $table,
      'id' => (string) $entity_type->getKey('id'),
      'langcode' => $entity_type->hasKey('langcode') ? (string) $entity_type->getKey('langcode') : NULL,
      'columns' => $columns,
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
   *   filter or patterns, or the query does not select from the table of its
   *   entity data.
   *
   * @throws \InvalidArgumentException
   *   When the entity type cannot be filtered.
   */
  public function addCondition(SelectInterface $query, string $entity_type_id): bool {
    $patterns = $this->testmode->getFilter($entity_type_id)?->getPatterns() ?? [];

    // An empty condition group compiles to invalid SQL.
    if ($patterns === []) {
      return FALSE;
    }

    $target = $this->target($entity_type_id);
    $alias = $this->tableAlias($query, $target['table']);

    if ($alias === NULL) {
      return FALSE;
    }

    $query->condition($this->likeGroup($query, $alias, $target['columns'], $patterns));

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
   *   type has no filter or patterns, or no entity matches.
   *
   * @throws \InvalidArgumentException
   *   When the entity type cannot be filtered.
   *
   * @see \Drupal\testmode\Testmode::getSearchApiMaxItems()
   */
  public function searchApiItemIds(string $entity_type_id): array {
    $patterns = $this->testmode->getFilter($entity_type_id)?->getPatterns() ?? [];

    if ($patterns === []) {
      return [];
    }

    $target = $this->target($entity_type_id);

    $query = $this->database->select($target['table'], 'e');
    $query->addField('e', $target['id'], 'id');
    $query->condition($this->likeGroup($query, 'e', $target['columns'], $patterns));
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
   * Gets the storage details of a content entity type stored in SQL tables.
   *
   * @param string $entity_type_id
   *   The entity type ID.
   *
   * @return array{0: \Drupal\Core\Entity\ContentEntityTypeInterface, 1: \Drupal\Core\Entity\Sql\DefaultTableMapping, 2: string}
   *   The entity type, its table mapping and the table of its entity data:
   *   the data table, or the base table when there is none.
   *
   * @throws \InvalidArgumentException
   *   When the entity type is not a content entity type stored in SQL tables.
   */
  protected function storage(string $entity_type_id): array {
    $entity_type = $this->entityTypeManager->getDefinition($entity_type_id, FALSE);

    if (!$entity_type instanceof ContentEntityTypeInterface) {
      throw new \InvalidArgumentException(sprintf('"%s" is not a content entity type.', $entity_type_id));
    }

    $storage = $this->entityTypeManager->getStorage($entity_type_id);
    $table_mapping = $storage instanceof SqlEntityStorageInterface ? $storage->getTableMapping() : NULL;

    if (!$table_mapping instanceof DefaultTableMapping) {
      throw new \InvalidArgumentException(sprintf('The entity type "%s" does not store its entities in SQL tables.', $entity_type_id));
    }

    return [$entity_type, $table_mapping, $table_mapping->getDataTable() ?? $table_mapping->getBaseTable()];
  }

  /**
   * Gets the reason why the patterns cannot match a field.
   *
   * @param \Drupal\Core\Field\FieldStorageDefinitionInterface $definition
   *   The field storage definition.
   * @param \Drupal\Core\Entity\Sql\DefaultTableMapping $table_mapping
   *   The table mapping of the entity type.
   * @param string $table
   *   The table of the entity data.
   *
   * @return string|null
   *   A message with placeholders for the field name, the entity type ID and
   *   the table. NULL when the patterns can match the field.
   */
  protected function unmatchableReason(FieldStorageDefinitionInterface $definition, DefaultTableMapping $table_mapping, string $table): ?string {
    // A field outside the table of the entity data would need a join.
    if (!$table_mapping->allowsSharedTableStorage($definition) || !in_array($definition->getName(), $table_mapping->getFieldNames($table), TRUE)) {
      return 'The field "%s" of the entity type "%s" is not stored in the "%s" table.';
    }

    $column_type = $definition->getSchema()['columns'][(string) $definition->getMainPropertyName()]['type'] ?? NULL;

    if (!in_array($column_type, self::TEXT_COLUMN_TYPES, TRUE)) {
      return 'The field "%s" of the entity type "%s" does not hold text.';
    }

    return NULL;
  }

  /**
   * Builds an OR group of LIKE conditions on columns.
   *
   * @param \Drupal\Core\Database\Query\SelectInterface $query
   *   The query that the group is for.
   * @param string $alias
   *   The alias of the table that holds the columns.
   * @param string[] $columns
   *   The columns.
   * @param string[] $patterns
   *   The patterns, in SQL LIKE format.
   *
   * @return \Drupal\Core\Database\Query\ConditionInterface
   *   The condition group, which holds when any column matches any pattern.
   */
  protected function likeGroup(SelectInterface $query, string $alias, array $columns, array $patterns): ConditionInterface {
    $group = $query->orConditionGroup();

    foreach ($columns as $column) {
      foreach ($patterns as $pattern) {
        $group->condition($alias . '.' . $column, $pattern, 'LIKE');
      }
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
