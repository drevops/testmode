<?php

declare(strict_types=1);

namespace Drupal\testmode;

use Drupal\Core\Config\Entity\ConfigEntityInterface;

/**
 * A filter of the views of 1 content entity type.
 *
 * The ID of the filter is the ID of the entity type that it filters.
 */
interface TestmodeFilterInterface extends ConfigEntityInterface {

  /**
   * Gets the views that the filter applies to.
   *
   * @return string[]
   *   View machine names. An entry with '*' matches any characters.
   */
  public function getViews(): array;

  /**
   * Sets the views that the filter applies to.
   *
   * @param string[]|string $views
   *   View machine names, as an array or 1 per line.
   *
   * @return $this
   */
  public function setViews(array|string $views): static;

  /**
   * Checks whether the filter applies to a view.
   *
   * @param string $view_id
   *   The machine name of the view.
   *
   * @return bool
   *   TRUE when an entry equals the view ID or matches it as a wildcard.
   */
  public function appliesToView(string $view_id): bool;

  /**
   * Gets the patterns that test content matches.
   *
   * @return string[]
   *   Patterns in SQL LIKE format.
   */
  public function getPatterns(): array;

  /**
   * Sets the patterns that test content matches.
   *
   * @param string[]|string $patterns
   *   Patterns, as an array or 1 per line.
   *
   * @return $this
   */
  public function setPatterns(array|string $patterns): static;

  /**
   * Gets the fields that the patterns match.
   *
   * @return string[]
   *   Field names. An entry with '*' matches any characters. Empty when the
   *   patterns match the label field.
   */
  public function getFields(): array;

  /**
   * Sets the fields that the patterns match.
   *
   * @param string[]|string $fields
   *   Field names, as an array or 1 per line.
   *
   * @return $this
   */
  public function setFields(array|string $fields): static;

  /**
   * Gets the settings of the entity type of the filter.
   *
   * @return array<string, mixed>
   *   The settings, keyed by name.
   */
  public function getSettings(): array;

  /**
   * Gets a setting of the entity type of the filter.
   *
   * @param string $key
   *   The setting name.
   * @param mixed $default
   *   The value when the setting is not stored.
   *
   * @return mixed
   *   The stored value or the default.
   */
  public function getSetting(string $key, mixed $default = NULL): mixed;

  /**
   * Sets a setting of the entity type of the filter.
   *
   * @param string $key
   *   The setting name.
   * @param mixed $value
   *   The value.
   *
   * @return $this
   */
  public function setSetting(string $key, mixed $value): static;

}
