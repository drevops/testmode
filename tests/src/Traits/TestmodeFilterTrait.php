<?php

declare(strict_types=1);

namespace Drupal\Tests\testmode\Traits;

use Drupal\testmode\Testmode;
use Drupal\testmode\TestmodeFilterInterface;

/**
 * Creates and updates Testmode filters in tests.
 */
trait TestmodeFilterTrait {

  /**
   * Saves values of the filter of an entity type, creating it when missing.
   *
   * @param string $entity_type_id
   *   The entity type ID.
   * @param array<string, mixed> $values
   *   Values keyed by 'views', 'patterns', 'fields' or 'settings'. Lists can
   *   be arrays or strings with 1 entry per line.
   *
   * @return \Drupal\testmode\TestmodeFilterInterface
   *   The saved filter.
   */
  protected function setFilter(string $entity_type_id, array $values): TestmodeFilterInterface {
    $filter = Testmode::getInstance()->getOrCreateFilter($entity_type_id);

    foreach ($values as $name => $value) {
      match ($name) {
        'views' => $filter->setViews($value),
        'patterns' => $filter->setPatterns($value),
        'fields' => $filter->setFields($value),
        'settings' => array_walk($value, static fn(mixed $setting, string $key): TestmodeFilterInterface => $filter->setSetting($key, $setting)),
        default => throw new \InvalidArgumentException(sprintf('Unknown filter value "%s".', $name)),
      };
    }

    $filter->save();

    return $filter;
  }

}
