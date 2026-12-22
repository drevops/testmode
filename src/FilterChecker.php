<?php

declare(strict_types=1);

namespace Drupal\testmode;

use Drupal\Core\Config\Entity\ConfigEntityInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Extension\ModuleHandlerInterface;

/**
 * Finds the problems of filters, such as fields or views that do not exist.
 */
class FilterChecker {

  /**
   * The severity of a problem that makes the filter match no item.
   */
  public const ERROR = 'error';

  /**
   * The severity of a problem that leaves the filter working.
   */
  public const WARNING = 'warning';

  public function __construct(
    protected FieldPathResolver $resolver,
    protected FilterListings $listings,
    protected EntityTypeManagerInterface $entityTypeManager,
    protected Testmode $testmode,
    protected ModuleHandlerInterface $moduleHandler,
  ) {
  }

  /**
   * Gets the problems that make a filter match no item.
   *
   * @param \Drupal\testmode\TestmodeFilterInterface $filter
   *   The filter.
   *
   * @return list<string>
   *   The messages. Empty when the conditions can be matched.
   */
  public function errors(TestmodeFilterInterface $filter): array {
    $entity_type_id = $filter->getTargetEntityTypeId();

    try {
      $this->resolver->mainTable($entity_type_id);
    }
    catch (\InvalidArgumentException $exception) {
      return [$exception->getMessage()];
    }

    if ($filter->getConditions() === []) {
      return ['The filter has no conditions.'];
    }

    $errors = [];
    foreach ($filter->getConditions() as $delta => $condition) {
      $number = $delta + 1;

      if (!in_array($condition['operator'], TestmodeFilterInterface::OPERATORS, TRUE)) {
        $errors[] = sprintf('Condition %d: the operator "%s" is unknown.', $number, $condition['operator']);
      }

      if ($condition['values'] === [] && ConditionOperators::valueCount($condition['operator']) !== 0) {
        $errors[] = sprintf('Condition %d has no values.', $number);
      }

      foreach ($this->conditionErrors($entity_type_id, $condition) as $message) {
        $errors[] = sprintf('Condition %d: %s', $number, $message);
      }
    }

    return $errors;
  }

  /**
   * Gets the problems of the field, operator and values of a condition.
   *
   * @param string $entity_type_id
   *   The entity type ID.
   * @param array{field: string, operator: string, values: list<string>} $condition
   *   The condition.
   *
   * @return array{field?: string, operator?: string, values?: string}
   *   A message per part with a problem. A field that does not resolve is the
   *   only problem reported. An unknown operator and missing values are left
   *   to the caller.
   */
  public function conditionErrors(string $entity_type_id, array $condition): array {
    try {
      $this->resolver->resolve($entity_type_id, $condition['field']);
    }
    catch (\InvalidArgumentException $exception) {
      return ['field' => $exception->getMessage()];
    }

    $operator = $condition['operator'];
    $kind = $this->resolver->kind($entity_type_id, $condition['field']);

    if (!in_array($operator, TestmodeFilterInterface::OPERATORS, TRUE)) {
      return [];
    }

    if (!in_array($operator, ConditionOperators::forKind($kind), TRUE)) {
      return ['operator' => sprintf('The operator "%s" does not apply to %s.', $operator, $this->resolver->label($entity_type_id, $condition['field']))];
    }

    $values = $condition['values'];
    $count = ConditionOperators::valueCount($operator);

    if ($values === [] || $count === 0) {
      return [];
    }

    if ($count === 1 && count($values) !== 1) {
      return ['values' => 'Enter exactly 1 value.'];
    }

    if ($count === 2 && count($values) !== 2) {
      return ['values' => 'Enter 2 values: the minimum, then the maximum.'];
    }

    $numeric = in_array($operator, ConditionOperators::NUMERIC, TRUE) ? $this->resolver->numericColumn($entity_type_id, $condition['field']) : NULL;

    foreach ($values as $value) {
      if ($numeric === 'integer' && preg_match('/^-?\d+$/', $value) !== 1) {
        return ['values' => sprintf('"%s" is not a whole number.', $value)];
      }

      if ($numeric === 'decimal' && !is_numeric($value)) {
        return ['values' => sprintf('"%s" is not a number.', $value)];
      }

      if (in_array($operator, ConditionOperators::RELATIVE_TIME, TRUE) && strtotime($value) === FALSE) {
        return ['values' => sprintf('"%s" is not a date or a relative time, such as -1 hour.', $value)];
      }
    }

    return [];
  }

  /**
   * Gets the problems of a filter.
   *
   * @param \Drupal\testmode\TestmodeFilterInterface $filter
   *   The filter.
   *
   * @return list<array{severity: string, message: string}>
   *   The problems, errors first. An error makes the filter match no item. A
   *   warning names a bundle or view that does not exist, or an option that
   *   has no effect. Modules can add and remove problems.
   *
   * @see hook_testmode_filter_problems_alter()
   */
  public function problems(TestmodeFilterInterface $filter): array {
    $problems = $this->findProblems($filter);

    $this->moduleHandler->alter('testmode_filter_problems', $problems, $filter);

    return array_values($problems);
  }

  /**
   * Finds the problems of a filter that the module checks for.
   *
   * @param \Drupal\testmode\TestmodeFilterInterface $filter
   *   The filter.
   *
   * @return list<array{severity: string, message: string}>
   *   The problems, errors first.
   */
  protected function findProblems(TestmodeFilterInterface $filter): array {
    $problems = [];
    foreach ($this->errors($filter) as $message) {
      $problems[] = ['severity' => self::ERROR, 'message' => $message];
    }

    $entity_type_id = $filter->getTargetEntityTypeId();

    if (!isset($this->resolver->filterableEntityTypes()[$entity_type_id])) {
      return $problems;
    }

    foreach ($filter->getConditions() as $delta => $condition) {
      $choices = in_array($condition['operator'], ['=', '!='], TRUE) ? $this->bundleChoices($entity_type_id, $condition['field']) : NULL;

      if ($choices === NULL) {
        continue;
      }

      foreach (array_diff($condition['values'], array_map(strval(...), array_keys($choices))) as $value) {
        $problems[] = ['severity' => self::WARNING, 'message' => sprintf('Condition %d: %s has no bundle "%s".', $delta + 1, $this->resolver->entityTypeLabel($entity_type_id), $value)];
      }
    }

    $view_storage = $this->entityTypeManager->hasDefinition('view') ? $this->entityTypeManager->getStorage('view') : NULL;

    foreach (['include' => $filter->getInclude(), 'exclude' => $filter->getExclude()] as $list => $entries) {
      foreach ($entries as $entry) {
        if (str_contains($entry, '*')) {
          continue;
        }

        $view = $view_storage?->load($entry);

        if (!$view instanceof ConfigEntityInterface) {
          $problems[] = ['severity' => self::WARNING, 'message' => sprintf('The view "%s" in the %s list does not exist.', $entry, $list)];
        }
        elseif (!$this->listings->listsEntityType($view, $entity_type_id)) {
          $problems[] = ['severity' => self::WARNING, 'message' => sprintf('The view "%s" in the %s list does not list %s items, so the filter never applies to it.', $entry, $list, $this->resolver->entityTypeLabel($entity_type_id))];
        }
      }
    }

    if ($filter->getInclude() === [] && ($entity_type_id !== 'taxonomy_term' || !$filter->includesTermsOverview())) {
      $problems[] = ['severity' => self::WARNING, 'message' => 'The include list is empty, so the filter applies to no listing.'];
    }

    if ($filter->includesTermsOverview() && $entity_type_id !== 'taxonomy_term') {
      $problems[] = ['severity' => self::WARNING, 'message' => 'The terms overview option has no effect, because it works only on a Taxonomy term filter.'];
    }

    return $problems;
  }

  /**
   * Gets the problems of every enabled filter.
   *
   * @return array<string, list<array{severity: string, message: string}>>
   *   The problems, keyed by the ID of each filter that has any.
   */
  public function check(): array {
    $problems = [];

    foreach ($this->testmode->getFilters() as $id => $filter) {
      if (!$filter->status()) {
        continue;
      }

      $filter_problems = $this->problems($filter);

      if ($filter_problems !== []) {
        $problems[$id] = $filter_problems;
      }
    }

    return $problems;
  }

  /**
   * Gets the bundles of an entity type when a field path names its bundle.
   *
   * @param string $entity_type_id
   *   The entity type ID.
   * @param string $path
   *   The field path.
   *
   * @return array<int|string, string>|null
   *   Bundle labels keyed by bundle ID, or NULL when the path does not name
   *   the bundle field of the entity type.
   */
  protected function bundleChoices(string $entity_type_id, string $path): ?array {
    $entity_type = $this->entityTypeManager->getDefinition($entity_type_id, FALSE);
    $bundle_key = $entity_type?->getKey('bundle');

    return is_string($bundle_key) && $bundle_key !== '' && $path === $bundle_key ? $this->resolver->choices($entity_type_id, $path) : NULL;
  }

}
