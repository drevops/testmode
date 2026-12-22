<?php

declare(strict_types=1);

namespace Drupal\testmode;

use Drupal\Core\Entity\ContentEntityTypeInterface;
use Drupal\Core\Entity\EntityFieldManagerInterface;
use Drupal\Core\Entity\EntityTypeBundleInfoInterface;
use Drupal\Core\Entity\EntityTypeInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Entity\Sql\DefaultTableMapping;
use Drupal\Core\Entity\Sql\SqlEntityStorageInterface;
use Drupal\Core\Extension\ModuleHandlerInterface;
use Drupal\Core\Field\FieldStorageDefinitionInterface;

/**
 * Resolves the field paths of filter conditions to SQL columns.
 *
 * A path names a field, a field property or a field of the entity that a
 * reference field points to: 'title', 'body.summary' or 'uid.entity.mail'.
 */
class FieldPathResolver {

  public function __construct(
    protected EntityTypeManagerInterface $entityTypeManager,
    protected EntityFieldManagerInterface $entityFieldManager,
    protected EntityTypeBundleInfoInterface $bundleInfo,
    protected ModuleHandlerInterface $moduleHandler,
  ) {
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
   * Gets the table that a listing of an entity type selects from.
   *
   * @param string $entity_type_id
   *   The entity type ID.
   *
   * @return string
   *   The data table, or the base table when the entity type has none.
   *
   * @throws \InvalidArgumentException
   *   When the entity type is not a content entity type stored in SQL tables.
   */
  public function mainTable(string $entity_type_id): string {
    $table_mapping = $this->storage($entity_type_id)[1];

    return $table_mapping->getDataTable() ?? $table_mapping->getBaseTable();
  }

  /**
   * Gets the entity type whose listings select from a table.
   *
   * @param string $table
   *   The table name.
   *
   * @return string|null
   *   The entity type ID, or NULL when no filterable entity type has the table
   *   as its main table.
   */
  public function entityTypeOfTable(string $table): ?string {
    foreach (array_keys($this->filterableEntityTypes()) as $entity_type_id) {
      if ($this->mainTable($entity_type_id) === $table) {
        return $entity_type_id;
      }
    }

    return NULL;
  }

  /**
   * Gets the ID column of the main table of an entity type.
   *
   * @param string $entity_type_id
   *   The entity type ID.
   *
   * @return string
   *   The column.
   */
  public function idColumn(string $entity_type_id): string {
    return (string) $this->storage($entity_type_id)[0]->getKey('id');
  }

  /**
   * Gets the langcode column of the main table of an entity type.
   *
   * @param string $entity_type_id
   *   The entity type ID.
   *
   * @return string|null
   *   The column, or NULL when the entity type has no langcode key.
   */
  public function langcodeColumn(string $entity_type_id): ?string {
    $entity_type = $this->storage($entity_type_id)[0];

    return $entity_type->hasKey('langcode') ? (string) $entity_type->getKey('langcode') : NULL;
  }

  /**
   * Resolves a field path.
   *
   * @param string $entity_type_id
   *   The entity type ID.
   * @param string $path
   *   The field path.
   *
   * @return non-empty-list<\Drupal\testmode\FieldColumn>
   *   The column of the value. A path through a reference field returns the
   *   column of the target ID first.
   *
   * @throws \InvalidArgumentException
   *   When the path does not resolve to a stored column.
   */
  public function resolve(string $entity_type_id, string $path): array {
    if ($path === '') {
      throw new \InvalidArgumentException('No field is selected.');
    }

    $parts = explode('.', $path);

    if (($parts[1] ?? NULL) !== 'entity') {
      if (count($parts) > 2) {
        throw new \InvalidArgumentException(sprintf('"%s" is not a valid field path.', $path));
      }

      return [$this->column($entity_type_id, $parts[0], $parts[1] ?? NULL)];
    }

    $reference = $this->column($entity_type_id, $parts[0], NULL);
    $target_type_id = $this->targetEntityTypeId($reference->definition);

    if ($target_type_id === NULL) {
      throw new \InvalidArgumentException(sprintf('"%s" is not a reference to content, so the path "%s" cannot go through it.', $parts[0], $path));
    }

    if (!isset($parts[2]) || $parts[2] === '') {
      throw new \InvalidArgumentException(sprintf('The path "%s" needs a field of %s after "entity".', $path, $this->entityTypeLabel($target_type_id)));
    }

    if (count($parts) > 4 || ($parts[3] ?? NULL) === 'entity') {
      throw new \InvalidArgumentException(sprintf('The path "%s" follows more than 1 reference.', $path));
    }

    return [$reference, $this->column($target_type_id, $parts[2], $parts[3] ?? NULL)];
  }

  /**
   * Gets the field paths that a condition can use, for a select list.
   *
   * @param string $entity_type_id
   *   The entity type ID.
   *
   * @return array<string, array<string, string>>
   *   Option labels keyed by field path, in groups: the fields of the entity
   *   type with their other stored properties, then the fields of the target
   *   of each reference field.
   */
  public function options(string $entity_type_id): array {
    $own = $this->fields($entity_type_id);
    $options = [];

    foreach ($own as $name => $definition) {
      $options[$name] = sprintf('%s (%s)', $definition->getLabel(), $name);

      foreach (array_keys($definition->getColumns()) as $property) {
        if ($property !== $definition->getMainPropertyName()) {
          $options[$name . '.' . $property] = sprintf('%s: %s (%s.%s)', $definition->getLabel(), $property, $name, $property);
        }
      }
    }

    $groups = [$this->entityTypeLabel($entity_type_id) => $options];

    foreach ($own as $name => $definition) {
      $target_type_id = $this->targetEntityTypeId($definition);

      if ($target_type_id === NULL) {
        continue;
      }

      $options = [];
      foreach ($this->fields($target_type_id) as $target_name => $target_definition) {
        $path = $name . '.entity.' . $target_name;
        $options[$path] = sprintf('%s (%s)', $target_definition->getLabel(), $path);
      }

      // The field name keeps 2 reference fields with 1 label apart.
      $groups[sprintf('%s (%s) → %s', $definition->getLabel(), $name, $this->entityTypeLabel($target_type_id))] = $options;
    }

    return $groups;
  }

  /**
   * Gets the values that a field path can hold, when they form a closed set.
   *
   * @param string $entity_type_id
   *   The entity type ID.
   * @param string $path
   *   The field path.
   *
   * @return array<int|string, string>|null
   *   Labels keyed by value, for bundle, boolean and list fields. NULL for
   *   other fields and for paths that do not resolve.
   */
  public function choices(string $entity_type_id, string $path): ?array {
    try {
      $columns = $this->resolve($entity_type_id, $path);
    }
    catch (\InvalidArgumentException) {
      return NULL;
    }

    $column = $columns[array_key_last($columns)];
    $definition = $column->definition;

    if ($column->property !== $definition->getMainPropertyName()) {
      return NULL;
    }

    if ($this->storage($column->entityTypeId)[0]->getKey('bundle') === $definition->getName()) {
      return array_map(static fn(array $info): string => (string) ($info['label'] ?? ''), $this->bundleInfo->getBundleInfo($column->entityTypeId));
    }

    if ($definition->getType() === 'boolean') {
      return ['1' => (string) ($definition->getSetting('on_label') ?? 'On'), '0' => (string) ($definition->getSetting('off_label') ?? 'Off')];
    }

    $allowed_values = $definition->getSetting('allowed_values');
    if (str_starts_with($definition->getType(), 'list_') && is_array($allowed_values) && $allowed_values !== []) {
      $choices = [];
      foreach ($allowed_values as $value => $label) {
        $choices[(string) $value] = (string) $label;
      }

      return $choices;
    }

    return NULL;
  }

  /**
   * Gets the kind of value that a field path holds.
   *
   * @param string $entity_type_id
   *   The entity type ID.
   * @param string $path
   *   The field path.
   *
   * @return string|null
   *   'bundle', 'reference', 'boolean', 'list', 'timestamp', 'datetime',
   *   'number' or 'text', which select the operators of a condition. NULL when
   *   the path does not resolve.
   */
  public function kind(string $entity_type_id, string $path): ?string {
    try {
      $columns = $this->resolve($entity_type_id, $path);
    }
    catch (\InvalidArgumentException) {
      return NULL;
    }

    return $this->columnKind($columns[array_key_last($columns)]);
  }

  /**
   * Gets the kind of value that a column holds.
   *
   * @param \Drupal\testmode\FieldColumn $column
   *   The column.
   *
   * @return string
   *   A key of ConditionOperators::BY_KIND, unless a module sets another one.
   *
   * @see hook_testmode_field_kind_alter()
   */
  public function columnKind(FieldColumn $column): string {
    $kind = $this->defaultKind($column);
    $definition = $column->definition;
    $property = $column->property;

    $this->moduleHandler->alter('testmode_field_kind', $kind, $definition, $property);

    return $kind;
  }

  /**
   * Gets the kind of value that a column holds, from its field type.
   *
   * @param \Drupal\testmode\FieldColumn $column
   *   The column.
   *
   * @return string
   *   A key of ConditionOperators::BY_KIND.
   */
  protected function defaultKind(FieldColumn $column): string {
    $definition = $column->definition;
    $type = $definition->getType();
    $main = $column->property === $definition->getMainPropertyName();

    if ($main && $this->storage($column->entityTypeId)[0]->getKey('bundle') === $definition->getName()) {
      return 'bundle';
    }

    if ($column->property === 'target_id' && $this->targetEntityTypeId($definition) !== NULL) {
      return 'reference';
    }

    if ($main && $type === 'boolean') {
      return 'boolean';
    }

    if ($main && str_starts_with($type, 'list_')) {
      return 'list';
    }

    if (in_array($type, ['created', 'changed', 'timestamp'], TRUE)) {
      return 'timestamp';
    }

    if (in_array($type, ['datetime', 'daterange'], TRUE)) {
      return 'datetime';
    }

    $column_type = $definition->getColumns()[$column->property]['type'] ?? '';

    return in_array($column_type, ['int', 'serial', 'float', 'numeric'], TRUE) ? 'number' : 'text';
  }

  /**
   * Gets whether the column of a field path holds numbers.
   *
   * @param string $entity_type_id
   *   The entity type ID.
   * @param string $path
   *   The field path.
   *
   * @return string|null
   *   'integer' or 'decimal' for a numeric column, such as an ID, a reference
   *   target ID or a boolean. NULL for other columns and for paths that do not
   *   resolve.
   */
  public function numericColumn(string $entity_type_id, string $path): ?string {
    try {
      $columns = $this->resolve($entity_type_id, $path);
    }
    catch (\InvalidArgumentException) {
      return NULL;
    }

    $column = $columns[array_key_last($columns)];

    return match ($column->definition->getColumns()[$column->property]['type'] ?? '') {
      'int', 'serial' => 'integer',
      'float', 'numeric' => 'decimal',
      default => NULL,
    };
  }

  /**
   * Gets the entity type that a field path references.
   *
   * @param string $entity_type_id
   *   The entity type ID.
   * @param string $path
   *   The field path.
   *
   * @return string|null
   *   The ID of the content entity type that the target ID of a reference
   *   field points to. NULL for any other path and for paths that do not
   *   resolve.
   */
  public function referenceTargetType(string $entity_type_id, string $path): ?string {
    try {
      $columns = $this->resolve($entity_type_id, $path);
    }
    catch (\InvalidArgumentException) {
      return NULL;
    }

    $column = $columns[array_key_last($columns)];

    return $column->property === 'target_id' ? $this->targetEntityTypeId($column->definition) : NULL;
  }

  /**
   * Gets the label of a field path.
   *
   * @param string $entity_type_id
   *   The entity type ID.
   * @param string $path
   *   The field path.
   *
   * @return string
   *   The field label, with the property when it is not the main property,
   *   and with the reference field first for a path through a reference. The
   *   path itself when it does not resolve.
   */
  public function label(string $entity_type_id, string $path): string {
    try {
      $columns = $this->resolve($entity_type_id, $path);
    }
    catch (\InvalidArgumentException) {
      return $path;
    }

    $labels = [];
    foreach ($columns as $column) {
      $label = (string) $column->definition->getLabel();
      $labels[] = $column->property === $column->definition->getMainPropertyName() ? $label : sprintf('%s (%s)', $label, $column->property);
    }

    return implode(' → ', $labels);
  }

  /**
   * Gets the label of an entity type.
   *
   * @param string $entity_type_id
   *   The entity type ID.
   *
   * @return string
   *   The label, or the ID when the entity type does not exist.
   */
  public function entityTypeLabel(string $entity_type_id): string {
    $entity_type = $this->entityTypeManager->getDefinition($entity_type_id, FALSE);

    return $entity_type === NULL ? $entity_type_id : (string) $entity_type->getLabel();
  }

  /**
   * Gets the stored fields of an entity type that a path can name.
   *
   * @param string $entity_type_id
   *   The entity type ID.
   *
   * @return array<string, \Drupal\Core\Field\FieldStorageDefinitionInterface>
   *   Field storage definitions keyed by field name and sorted by label.
   */
  protected function fields(string $entity_type_id): array {
    $fields = [];

    // A filter keeps its entity type ID after the module code is removed.
    if ($this->entityTypeManager->getDefinition($entity_type_id, FALSE) === NULL) {
      return $fields;
    }

    foreach ($this->entityFieldManager->getFieldStorageDefinitions($entity_type_id) as $name => $definition) {
      try {
        $this->column($entity_type_id, (string) $name, NULL);
        $fields[(string) $name] = $definition;
      }
      catch (\InvalidArgumentException) {
        continue;
      }
    }

    uasort($fields, static fn(FieldStorageDefinitionInterface $a, FieldStorageDefinitionInterface $b): int => strnatcasecmp((string) $a->getLabel(), (string) $b->getLabel()));

    return $fields;
  }

  /**
   * Gets the column of a field property.
   *
   * @param string $entity_type_id
   *   The entity type ID.
   * @param string $field_name
   *   The field name.
   * @param string|null $property
   *   The property, or NULL for the main property.
   *
   * @return \Drupal\testmode\FieldColumn
   *   The column.
   *
   * @throws \InvalidArgumentException
   *   When the field or property does not exist or is not stored in a table
   *   of the entity type.
   */
  protected function column(string $entity_type_id, string $field_name, ?string $property): FieldColumn {
    [$entity_type, $table_mapping] = $this->storage($entity_type_id);
    $definition = $this->entityFieldManager->getFieldStorageDefinitions($entity_type_id)[$field_name] ?? NULL;

    if ($definition === NULL) {
      throw new \InvalidArgumentException(sprintf('%s has no field "%s".', $entity_type->getLabel(), $field_name));
    }

    // A password hash would leak through the preview count of a LIKE pattern.
    if ($definition->getType() === 'password') {
      throw new \InvalidArgumentException(sprintf('The field "%s" of %s holds a password, so it cannot be matched.', $field_name, $entity_type->getLabel()));
    }

    if ($definition->hasCustomStorage()) {
      throw new \InvalidArgumentException(sprintf('The field "%s" of %s is not stored in a table of its own, so it cannot be matched.', $field_name, $entity_type->getLabel()));
    }

    $property ??= (string) $definition->getMainPropertyName();

    if (!array_key_exists($property, $definition->getColumns())) {
      throw new \InvalidArgumentException(sprintf('The field "%s" of %s has no property "%s".', $field_name, $entity_type->getLabel(), $property));
    }

    $column_name = $table_mapping->getFieldColumnName($definition, $property);
    $id_column = (string) $entity_type->getKey('id');

    if (!$table_mapping->allowsSharedTableStorage($definition)) {
      $translatable = $definition->isTranslatable();

      return new FieldColumn($entity_type_id, $definition, $property, $table_mapping->getDedicatedDataTableName($definition), $column_name, 'entity_id', $translatable ? 'langcode' : NULL, FALSE, TRUE, $translatable ? $this->untranslatableBundles($entity_type_id, $field_name) : []);
    }

    $main_table = $table_mapping->getDataTable() ?? $table_mapping->getBaseTable();

    foreach (array_unique([$main_table, $table_mapping->getBaseTable()]) as $table) {
      if (in_array($field_name, $table_mapping->getFieldNames($table), TRUE)) {
        return new FieldColumn($entity_type_id, $definition, $property, $table, $column_name, $id_column, NULL, $table === $main_table, FALSE);
      }
    }

    throw new \InvalidArgumentException(sprintf('The field "%s" of %s is not stored in a table that a listing can match.', $field_name, $entity_type->getLabel()));
  }

  /**
   * Gets the bundle column of the main table of an entity type.
   *
   * @param string $entity_type_id
   *   The entity type ID.
   *
   * @return string|null
   *   The column, or NULL when the entity type has no bundle field in its main
   *   table.
   */
  public function bundleColumn(string $entity_type_id): ?string {
    $bundle_key = $this->storage($entity_type_id)[0]->getKey('bundle');

    if (!is_string($bundle_key) || $bundle_key === '') {
      return NULL;
    }

    try {
      $column = $this->column($entity_type_id, $bundle_key, NULL);
    }
    catch (\InvalidArgumentException) {
      return NULL;
    }

    return $column->inMainTable ? $column->column : NULL;
  }

  /**
   * Gets the bundles in which a field is untranslatable.
   *
   * @param string $entity_type_id
   *   The entity type ID.
   * @param string $field_name
   *   The field name.
   *
   * @return string[]
   *   The bundle IDs.
   */
  protected function untranslatableBundles(string $entity_type_id, string $field_name): array {
    $bundles = [];

    foreach (array_keys($this->bundleInfo->getBundleInfo($entity_type_id)) as $bundle) {
      $definition = $this->entityFieldManager->getFieldDefinitions($entity_type_id, (string) $bundle)[$field_name] ?? NULL;

      if ($definition !== NULL && !$definition->isTranslatable()) {
        $bundles[] = (string) $bundle;
      }
    }

    return $bundles;
  }

  /**
   * Gets the target entity type of a reference field.
   *
   * @param \Drupal\Core\Field\FieldStorageDefinitionInterface $definition
   *   The field storage definition.
   *
   * @return string|null
   *   The ID of the target entity type when it is filterable, NULL otherwise.
   */
  protected function targetEntityTypeId(FieldStorageDefinitionInterface $definition): ?string {
    $target_type_id = $definition->getSetting('target_type');

    if (!is_string($target_type_id) || $definition->getMainPropertyName() !== 'target_id') {
      return NULL;
    }

    return isset($this->filterableEntityTypes()[$target_type_id]) ? $target_type_id : NULL;
  }

  /**
   * Gets the storage details of a content entity type stored in SQL tables.
   *
   * @param string $entity_type_id
   *   The entity type ID.
   *
   * @return array{0: \Drupal\Core\Entity\ContentEntityTypeInterface, 1: \Drupal\Core\Entity\Sql\DefaultTableMapping}
   *   The entity type and its table mapping.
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
      throw new \InvalidArgumentException(sprintf('%s does not store its entities in SQL tables.', $entity_type->getLabel()));
    }

    return [$entity_type, $table_mapping];
  }

}
