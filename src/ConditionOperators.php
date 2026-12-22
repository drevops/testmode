<?php

declare(strict_types=1);

namespace Drupal\testmode;

use Drupal\Core\StringTranslation\TranslatableMarkup;

/**
 * Defines the operators of filter conditions and the fields they apply to.
 *
 * A positive operator holds when any value of the field satisfies it. A
 * negative operator holds when no value satisfies its positive counterpart,
 * including when the field has no value.
 */
class ConditionOperators {

  /**
   * The negative operators, keyed to their positive counterparts.
   */
  public const NEGATIVE = [
    'NOT LIKE' => 'LIKE',
    '!=' => '=',
    'NOT CONTAINS' => 'CONTAINS',
    'EMPTY' => 'NOT EMPTY',
  ];

  /**
   * The operators that take patterns or text, keyed to their LIKE format.
   *
   * The format wraps the escaped value, except for 'LIKE', whose values are
   * patterns already.
   */
  public const LIKE_FORMATS = [
    'LIKE' => '',
    'CONTAINS' => '%%%s%%',
    'STARTS_WITH' => '%s%%',
    'ENDS_WITH' => '%%%s',
  ];

  /**
   * The operators that take exactly 1 value.
   */
  public const SINGLE_VALUE = ['<', '<=', '>', '>=', 'NEWER', 'OLDER'];

  /**
   * The operators that compare a date with a relative or absolute time.
   */
  public const RELATIVE_TIME = ['NEWER', 'OLDER'];

  /**
   * The operators that compare numbers.
   */
  public const NUMERIC = ['=', '!=', '<', '<=', '>', '>=', 'BETWEEN'];

  /**
   * The operators that each kind of field offers, in the order of the form.
   */
  public const BY_KIND = [
    'text' => ['CONTAINS', 'NOT CONTAINS', 'STARTS_WITH', 'ENDS_WITH', '=', '!=', 'LIKE', 'NOT LIKE', 'NOT EMPTY', 'EMPTY'],
    'number' => ['=', '!=', '<', '<=', '>', '>=', 'BETWEEN', 'NOT EMPTY', 'EMPTY'],
    'timestamp' => ['NEWER', 'OLDER', 'NOT EMPTY', 'EMPTY'],
    'datetime' => ['NEWER', 'OLDER', 'NOT EMPTY', 'EMPTY'],
    'boolean' => ['=', '!='],
    'bundle' => ['=', '!=', 'LIKE', 'NOT LIKE'],
    'list' => ['=', '!=', 'LIKE', 'NOT LIKE', 'NOT EMPTY', 'EMPTY'],
    'reference' => ['=', '!=', 'NOT EMPTY', 'EMPTY'],
  ];

  /**
   * Gets the labels of the operators.
   *
   * @return array<string, \Drupal\Core\StringTranslation\TranslatableMarkup>
   *   Labels keyed by operator.
   */
  public static function labels(): array {
    return [
      'CONTAINS' => new TranslatableMarkup('contains'),
      'NOT CONTAINS' => new TranslatableMarkup("doesn't contain"),
      'STARTS_WITH' => new TranslatableMarkup('starts with'),
      'ENDS_WITH' => new TranslatableMarkup('ends with'),
      '=' => new TranslatableMarkup('is'),
      '!=' => new TranslatableMarkup('is not'),
      'LIKE' => new TranslatableMarkup('matches pattern'),
      'NOT LIKE' => new TranslatableMarkup("doesn't match pattern"),
      'NOT EMPTY' => new TranslatableMarkup('is not empty'),
      'EMPTY' => new TranslatableMarkup('is empty'),
      '<' => new TranslatableMarkup('is less than'),
      '<=' => new TranslatableMarkup('is at most'),
      '>' => new TranslatableMarkup('is greater than'),
      '>=' => new TranslatableMarkup('is at least'),
      'BETWEEN' => new TranslatableMarkup('is between'),
      'NEWER' => new TranslatableMarkup('is newer than'),
      'OLDER' => new TranslatableMarkup('is older than'),
    ];
  }

  /**
   * Gets the positive counterpart of an operator.
   *
   * @param string $operator
   *   The operator.
   *
   * @return string
   *   The positive operator, or the operator itself when it is positive.
   */
  public static function positive(string $operator): string {
    return self::NEGATIVE[$operator] ?? $operator;
  }

  /**
   * Checks whether an operator is negative.
   *
   * @param string $operator
   *   The operator.
   *
   * @return bool
   *   TRUE when the operator holds for none of the values.
   */
  public static function isNegative(string $operator): bool {
    return isset(self::NEGATIVE[$operator]);
  }

  /**
   * Gets the number of values that an operator takes.
   *
   * @param string $operator
   *   The operator.
   *
   * @return int|null
   *   0, 1 or 2, or NULL for 1 or more.
   */
  public static function valueCount(string $operator): ?int {
    return match (TRUE) {
      self::positive($operator) === 'NOT EMPTY' => 0,
      in_array($operator, self::SINGLE_VALUE, TRUE) => 1,
      $operator === 'BETWEEN' => 2,
      default => NULL,
    };
  }

  /**
   * Gets the operators that a kind of field offers.
   *
   * @param string|null $kind
   *   The kind from FieldPathResolver::kind(), or NULL for a field that does
   *   not resolve.
   *
   * @return string[]
   *   The operators. A field that does not resolve offers the text operators.
   */
  public static function forKind(?string $kind): array {
    return self::BY_KIND[$kind ?? 'text'] ?? self::BY_KIND['text'];
  }

}
