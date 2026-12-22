<?php

declare(strict_types=1);

namespace Drupal\testmode;

use Drupal\Core\Config\Entity\ConfigEntityInterface;

/**
 * Keeps the items of 1 entity type that match all of its conditions.
 *
 * A filter applies to the listings of its entity type whose view ID matches
 * an include entry and no exclude entry. When several filters apply to a
 * listing, an item stays when it matches any of them.
 */
interface TestmodeFilterInterface extends ConfigEntityInterface {

  /**
   * The condition operators.
   *
   * @see \Drupal\testmode\ConditionOperators
   */
  public const OPERATORS = [
    'LIKE',
    'NOT LIKE',
    '=',
    '!=',
    'CONTAINS',
    'NOT CONTAINS',
    'STARTS_WITH',
    'ENDS_WITH',
    'EMPTY',
    'NOT EMPTY',
    '<',
    '<=',
    '>',
    '>=',
    'BETWEEN',
    'NEWER',
    'OLDER',
  ];

  /**
   * Gets the ID of the entity type that the filter applies to.
   *
   * @return string
   *   The entity type ID.
   */
  public function getTargetEntityTypeId(): string;

  /**
   * Sets the ID of the entity type that the filter applies to.
   *
   * @param string $entity_type_id
   *   The entity type ID.
   *
   * @return $this
   */
  public function setTargetEntityTypeId(string $entity_type_id): static;

  /**
   * Gets the views that the filter applies to.
   *
   * @return string[]
   *   View machine names, or wildcards where '*' matches any characters.
   */
  public function getInclude(): array;

  /**
   * Sets the views that the filter applies to.
   *
   * @param string[]|string $views
   *   View machine names or wildcards, as an array or 1 per line.
   *
   * @return $this
   */
  public function setInclude(array|string $views): static;

  /**
   * Gets the views that the filter never applies to.
   *
   * @return string[]
   *   View machine names, or wildcards where '*' matches any characters.
   */
  public function getExclude(): array;

  /**
   * Sets the views that the filter never applies to.
   *
   * @param string[]|string $views
   *   View machine names or wildcards, as an array or 1 per line.
   *
   * @return $this
   */
  public function setExclude(array|string $views): static;

  /**
   * Checks whether the filter applies to the core terms overview page.
   *
   * @return bool
   *   TRUE when the option is on. Only filters of taxonomy terms use it.
   */
  public function includesTermsOverview(): bool;

  /**
   * Sets whether the filter applies to the core terms overview page.
   *
   * @param bool $value
   *   TRUE to filter the terms overview page.
   *
   * @return $this
   */
  public function setTermsOverview(bool $value): static;

  /**
   * Gets the conditions.
   *
   * @return list<array{field: string, operator: string, values: list<string>}>
   *   The conditions, all of which an item matches. 'field' is a field path,
   *   such as 'title', 'body.summary' or 'uid.entity.mail', 'operator' is 1 of
   *   self::OPERATORS and 'values' holds patterns in SQL LIKE format for the
   *   'LIKE' operators, a date or relative time for 'NEWER' and 'OLDER', and
   *   plain values otherwise.
   */
  public function getConditions(): array;

  /**
   * Sets the conditions.
   *
   * @param array<array{field?: mixed, operator?: mixed, values?: mixed}> $conditions
   *   The conditions, in the format of self::getConditions(). Values can be a
   *   string with 1 value per line. Empty values are dropped.
   *
   * @return $this
   */
  public function setConditions(array $conditions): static;

  /**
   * Checks whether the filter applies to a view.
   *
   * @param string $view_id
   *   The machine name of the view.
   *
   * @return bool
   *   TRUE when the view matches an include entry and no exclude entry. The
   *   entity type of the view is not checked.
   */
  public function appliesToView(string $view_id): bool;

}
