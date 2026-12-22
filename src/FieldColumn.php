<?php

declare(strict_types=1);

namespace Drupal\testmode;

use Drupal\Core\Field\FieldStorageDefinitionInterface;

/**
 * The SQL table and column that hold 1 property of a field.
 */
class FieldColumn {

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
  ) {
  }

}
