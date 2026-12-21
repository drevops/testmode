<?php

declare(strict_types=1);

namespace Drupal\testmode;

use Drupal\Core\Cache\Cache;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\State\StateInterface;

/**
 * Stores the test mode flag and the global settings, and loads the filters.
 *
 * Each filter is a 'testmode_filter' config entity, whose ID is the ID of the
 * entity type that it filters.
 *
 * @package Drupal\testmode
 */
class Testmode {

  /**
   * Cache tag of every view that test mode can filter.
   */
  public const CACHE_VIEWS = 'testmode:views';

  /**
   * The Search API item limit when the setting is missing or invalid.
   */
  public const SEARCH_API_MAX_ITEMS = 100;

  public function __construct(
    protected ConfigFactoryInterface $configFactory,
    protected StateInterface $state,
    protected EntityTypeManagerInterface $entityTypeManager,
  ) {
  }

  /**
   * Get the Testmode service of the current container.
   *
   * @return \Drupal\testmode\Testmode
   *   Instance of the Testmode class.
   */
  public static function getInstance(): Testmode {
    return \Drupal::service(self::class);
  }

  /**
   * Enable test mode.
   *
   * @return \Drupal\testmode\Testmode
   *   Current class instance.
   */
  public function enableTestMode(): Testmode {
    if (!$this->isTestMode()) {
      $this->setMode(TRUE);
      $this->invalidateCaches();
    }
    return $this;
  }

  /**
   * Disable test mode.
   *
   * @return \Drupal\testmode\Testmode
   *   Current class instance.
   */
  public function disableTestMode(): Testmode {
    if ($this->isTestMode()) {
      $this->setMode(FALSE);
      $this->invalidateCaches();
    }
    return $this;
  }

  /**
   * Toggle test mode.
   *
   * @param bool $enable
   *   Flag to enable test mode.
   *
   * @return \Drupal\testmode\Testmode
   *   Current class instance.
   */
  public function toggleTestMode(bool $enable): Testmode {
    $enable ? $this->enableTestMode() : $this->disableTestMode();

    return $this;
  }

  /**
   * Invalidate caches.
   *
   * @return \Drupal\testmode\Testmode
   *   Current class instance.
   */
  public function invalidateCaches(): Testmode {
    Cache::invalidateTags([self::CACHE_VIEWS]);
    return $this;
  }

  /**
   * Check if test mode is enabled.
   *
   * @return bool
   *   TRUE if test mode is enabled, FALSE otherwise.
   */
  public function isTestMode(): bool {
    return (bool) $this->state->get('testmode.enabled');
  }

  /**
   * Set test mode.
   *
   * @param bool $value
   *   Flag to set test mode.
   *
   * @return \Drupal\testmode\Testmode
   *   Current class instance.
   */
  protected function setMode(bool $value): Testmode {
    $value ? $this->state->set('testmode.enabled', TRUE) : $this->state->delete('testmode.enabled');

    return $this;
  }

  /**
   * Gets the filters.
   *
   * @return array<string, \Drupal\testmode\TestmodeFilterInterface>
   *   The filters, keyed by entity type ID, in the order of their IDs.
   *
   * @phpstan-impure
   */
  public function getFilters(): array {
    $filters = array_filter($this->entityTypeManager->getStorage('testmode_filter')->loadMultiple(), static fn(EntityInterface $filter): bool => $filter instanceof TestmodeFilterInterface);
    ksort($filters);

    return $filters;
  }

  /**
   * Gets the filter of an entity type.
   *
   * @param string $entity_type_id
   *   The entity type ID.
   *
   * @return \Drupal\testmode\TestmodeFilterInterface|null
   *   The filter, or NULL when the entity type has none.
   *
   * @phpstan-impure
   */
  public function getFilter(string $entity_type_id): ?TestmodeFilterInterface {
    $filter = $this->entityTypeManager->getStorage('testmode_filter')->load($entity_type_id);

    return $filter instanceof TestmodeFilterInterface ? $filter : NULL;
  }

  /**
   * Gets the filter of an entity type, or a new unsaved one.
   *
   * @param string $entity_type_id
   *   The entity type ID.
   *
   * @return \Drupal\testmode\TestmodeFilterInterface
   *   The filter.
   */
  public function getOrCreateFilter(string $entity_type_id): TestmodeFilterInterface {
    $filter = $this->getFilter($entity_type_id) ?? $this->entityTypeManager->getStorage('testmode_filter')->create(['id' => $entity_type_id]);

    if (!$filter instanceof TestmodeFilterInterface) {
      throw new \UnexpectedValueException('The Testmode filter storage created an entity of another class.');
    }

    return $filter;
  }

  /**
   * Get the Search API item limit.
   *
   * The maximum number of matching item IDs that filter a Search API view.
   *
   * @return int
   *   The limit. 100 when the setting is missing or is not a positive
   *   integer.
   */
  public function getSearchApiMaxItems(): int {
    $value = $this->configFactory->get('testmode.settings')->get('search_api_max_items');

    return is_int($value) && $value > 0 ? $value : self::SEARCH_API_MAX_ITEMS;
  }

  /**
   * Set the Search API item limit.
   *
   * @param int $value
   *   The limit, 1 or more.
   *
   * @return \Drupal\testmode\Testmode
   *   Current class instance.
   *
   * @throws \InvalidArgumentException
   *   When the value is less than 1.
   */
  public function setSearchApiMaxItems(int $value): Testmode {
    if ($value < 1) {
      throw new \InvalidArgumentException(sprintf('The Search API item limit must be 1 or more, %d given.', $value));
    }

    $this->configFactory->getEditable('testmode.settings')->set('search_api_max_items', $value)->save();

    return $this;
  }

  /**
   * Match a subject to an SQL LIKE pattern.
   *
   * The pattern matches the whole subject, case-insensitively, as LIKE does
   * under the default collations of the Drupal database drivers.
   *
   * Not called in this module; other modules can call it from their alter
   * hooks.
   *
   * @param string $like_pattern
   *   Pattern in SQL LIKE format: '%' matches any number of characters, '_'
   *   matches 1 character and '\' escapes the next character.
   * @param string $subject
   *   String subject to match.
   *
   * @return bool
   *   TRUE if subject matches pattern, FALSE otherwise.
   */
  public static function matchLike(string $like_pattern, string $subject): bool {
    $characters = mb_str_split($like_pattern);
    $count = count($characters);
    $regex = '';

    for ($i = 0; $i < $count; $i++) {
      $character = $characters[$i];

      if ($character === '\\' && $i + 1 < $count) {
        $regex .= preg_quote($characters[++$i], '/');
        continue;
      }

      $regex .= match ($character) {
        '%' => '.*',
        '_' => '.',
        default => preg_quote($character, '/'),
      };
    }

    return preg_match('/\A' . $regex . '\z/isu', $subject) === 1;
  }

  /**
   * Match a subject to a wildcard pattern.
   *
   * @param string $pattern
   *   The pattern, where '*' matches any number of characters. Every other
   *   character matches itself.
   * @param string $subject
   *   String subject to match.
   *
   * @return bool
   *   TRUE when the pattern matches the whole subject.
   */
  public static function matchWildcard(string $pattern, string $subject): bool {
    $regex = str_replace('\*', '.*', preg_quote($pattern, '/'));

    return preg_match('/\A' . $regex . '\z/su', $subject) === 1;
  }

  /**
   * Convert a multi-line string or an array into a list of non-empty lines.
   *
   * @param string[]|string $string
   *   String delimited by a new line, or an array of lines.
   *
   * @return string[]
   *   Trimmed lines, without empty ones.
   */
  public static function multilineToArray(array|string $string): array {
    $lines = is_array($string) ? $string : explode("\n", str_replace("\r\n", "\n", $string));
    $lines = array_map(trim(...), $lines);

    return array_values(array_filter($lines, static fn(string $line): bool => $line !== ''));
  }

  /**
   * Convert an array or a string into a multi-line string.
   *
   * @param string[]|string $array
   *   Array of lines, or a single line.
   *
   * @return string
   *   Non-empty lines delimited by a new line.
   */
  public static function arrayToMultiline(array|string $array): string {
    $array = is_array($array) ? $array : [$array];

    return implode(PHP_EOL, array_filter($array, static fn(string $line): bool => $line !== ''));
  }

}
