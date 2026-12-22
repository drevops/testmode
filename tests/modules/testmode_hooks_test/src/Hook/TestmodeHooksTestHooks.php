<?php

declare(strict_types=1);

namespace Drupal\testmode_hooks_test\Hook;

use Drupal\Core\Field\FieldStorageDefinitionInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\State\StateInterface;
use Drupal\testmode\FilterChecker;
use Drupal\testmode\Testmode;
use Drupal\testmode\TestmodeFilterInterface;

/**
 * Implements the Testmode hooks with the values that a test puts in state.
 */
class TestmodeHooksTestHooks {

  public function __construct(
    protected StateInterface $state,
    protected Testmode $testmode,
  ) {
  }

  /**
   * Implements hook_testmode_mode_change().
   */
  #[Hook('testmode_mode_change')]
  public function modeChange(bool $enabled): void {
    $calls = $this->state->get('testmode_hooks_test.mode_changes', []);
    $calls[] = ['enabled' => $enabled, 'stored' => $this->testmode->isTestMode()];
    $this->state->set('testmode_hooks_test.mode_changes', $calls);
  }

  /**
   * Implements hook_testmode_listing_filters_alter().
   *
   * @param string[] $filter_ids
   *   The filter IDs.
   * @param string $entity_type_id
   *   The entity type ID.
   * @param string|null $view_id
   *   The view ID.
   */
  #[Hook('testmode_listing_filters_alter')]
  public function listingFiltersAlter(array &$filter_ids, string $entity_type_id, ?string $view_id): void {
    $this->state->set('testmode_hooks_test.listing', [$filter_ids, $entity_type_id, $view_id]);
    $filter_ids = $this->state->get('testmode_hooks_test.filter_ids') ?? $filter_ids;
  }

  /**
   * Implements hook_testmode_field_kind_alter().
   */
  #[Hook('testmode_field_kind_alter')]
  public function fieldKindAlter(string &$kind, FieldStorageDefinitionInterface $definition, string $property): void {
    $kind = $this->state->get('testmode_hooks_test.kinds', [])[$definition->getName() . '.' . $property] ?? $kind;
  }

  /**
   * Implements hook_testmode_filter_problems_alter().
   *
   * @param array<int, array{severity: string, message: string}> $problems
   *   The problems.
   * @param \Drupal\testmode\TestmodeFilterInterface $filter
   *   The filter.
   */
  #[Hook('testmode_filter_problems_alter')]
  public function filterProblemsAlter(array &$problems, TestmodeFilterInterface $filter): void {
    $hidden = $this->state->get('testmode_hooks_test.hidden_problem');
    $problems = array_filter($problems, static fn(array $problem): bool => $problem['message'] !== $hidden);

    $message = $this->state->get('testmode_hooks_test.added_warnings', [])[$filter->id()] ?? NULL;

    if (is_string($message)) {
      $problems[] = ['severity' => FilterChecker::WARNING, 'message' => $message];
    }
  }

}
