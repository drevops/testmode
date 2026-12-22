<?php

declare(strict_types=1);

namespace Drupal\testmode;

use Drupal\Core\Field\FieldStorageDefinitionInterface;

/**
 * The SQL table and column that hold 1 property of a field.
 *
 * A field in a dedicated table of a translatable storage can still be
 * untranslatable in some bundles. Those bundles store 1 row per entity, in the
 * default language.
 */
class FieldColumn {

  /**
   * Constructs the column.
   *
   * @param string $entityTypeId
   *   The ID of the entity type of the field.
   * @param \Drupal\Core\Field\FieldStorageDefinitionInterface $definition
   *   The field storage definition.
   * @param string $property
   *   The property of the field.
   * @param string $table
   *   The table that holds the column.
   * @param string $column
   *   The column of the property.
   * @param string $entityIdColumn
   *   The column of the table that holds the entity ID.
   * @param string|null $langcodeColumn
   *   The column of a dedicated table that holds the language of a
   *   translatable field, NULL otherwise.
   * @param bool $inMainTable
   *   TRUE when the table is the main table of the entity type.
   * @param bool $dedicated
   *   TRUE when the table is a dedicated field table.
   * @param string[] $untranslatableBundles
   *   The bundles in which a translatable dedicated field is untranslatable.
   */
  public function __construct(
    public readonly string $entityTypeId,
    public readonly FieldStorageDefinitionInterface $definition,
    public readonly string $property,
    public readonly string $table,
    public readonly string $column,
    public readonly string $entityIdColumn,
    public readonly ?string $langcodeColumn,
    public readonly bool $inMainTable,
    public readonly bool $dedicated,
    public readonly array $untranslatableBundles = [],
  ) {
  }

}
