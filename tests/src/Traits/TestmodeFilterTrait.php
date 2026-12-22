<?php

declare(strict_types=1);

namespace Drupal\Tests\testmode\Traits;

use Drupal\testmode\Entity\TestmodeFilter;
use Drupal\testmode\TestmodeFilterInterface;

/**
 * Creates and updates Testmode filters in tests.
 */
trait TestmodeFilterTrait {

  /**
   * Saves a filter, replacing its values when it exists.
   *
   * @param string $id
   *   The filter ID.
   * @param string $entity_type_id
   *   The entity type ID.
   * @param array<int, array{0: string, 1: string, 2: string[]|string}> $conditions
   *   The conditions as [field, operator, values] tuples.
   * @param array<string, mixed> $values
   *   Other values keyed by 'include', 'exclude', 'terms_overview', 'status'
   *   or 'label'. The filter includes every view by default.
   *
   * @return \Drupal\testmode\TestmodeFilterInterface
   *   The saved filter.
   */
  protected function saveFilter(string $id, string $entity_type_id, array $conditions, array $values = []): TestmodeFilterInterface {
    $filter = TestmodeFilter::load($id) ?? TestmodeFilter::create(['id' => $id, 'label' => $id]);

    $filter
      ->setTargetEntityTypeId($entity_type_id)
      ->setInclude($values['include'] ?? ['*'])
      ->setExclude($values['exclude'] ?? [])
      ->setTermsOverview((bool) ($values['terms_overview'] ?? FALSE))
      ->setConditions(array_map(static fn(array $condition): array => ['field' => $condition[0], 'operator' => $condition[1], 'values' => $condition[2]], $conditions))
      ->setStatus((bool) ($values['status'] ?? TRUE));

    if (isset($values['label'])) {
      $filter->set('label', $values['label']);
    }

    $filter->save();

    return $filter;
  }

}
