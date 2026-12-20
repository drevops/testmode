<?php

declare(strict_types=1);

namespace Drupal\testmode;

use Drupal\Core\Cache\Cache;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\State\StateInterface;

/**
 * Stores the test mode flag and the settings of the pattern filters.
 *
 * @package Drupal\testmode
 */
class Testmode {

  /**
   * Cache tag of every view that test mode can filter.
   */
  public const CACHE_VIEWS = 'testmode:views';

  public function __construct(
    protected ConfigFactoryInterface $configFactory,
    protected StateInterface $state,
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

  // phpcs:disable Drupal.Commenting.Deprecated.DeprecatedMissingSeeTag, Drupal.Semantics.FunctionTriggerError.TriggerErrorTextLayoutStrict -- No change record exists to link.

  /**
   * Invalidate caches.
   *
   * @return \Drupal\testmode\Testmode
   *   Current class instance.
   *
   * @deprecated in testmode:2.9.0 and is removed from testmode:3.0.0. Use
   *   \Drupal\testmode\Testmode::invalidateCaches() instead.
   */
  public function invalidateCahes(): Testmode {
    @trigger_error('Testmode::invalidateCahes() is deprecated in testmode:2.9.0 and is removed from testmode:3.0.0. Use Testmode::invalidateCaches() instead.', E_USER_DEPRECATED);

    return $this->invalidateCaches();
  }

  // phpcs:enable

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
   * Get node views machine names.
   *
   * @return string[]
   *   Array of node views machine names.
   */
  public function getNodeViews(): array {
    return $this->getList('views_node');
  }

  /**
   * Set node views machine names.
   *
   * @param string[]|string $value
   *   String delimited by a new line or an array.
   *
   * @return \Drupal\testmode\Testmode
   *   Current class instance.
   */
  public function setNodeViews(array|string $value): Testmode {
    return $this->saveSetting('views_node', self::multilineToArray($value));
  }

  /**
   * Get term views machine names.
   *
   * @return string[]
   *   Array of term views machine names.
   */
  public function getTermViews(): array {
    return $this->getList('views_term');
  }

  /**
   * Set term views machine names.
   *
   * @param string[]|string $value
   *   String delimited by a new line or an array.
   *
   * @return \Drupal\testmode\Testmode
   *   Current class instance.
   */
  public function setTermViews(array|string $value): Testmode {
    return $this->saveSetting('views_term', self::multilineToArray($value));
  }

  /**
   * Get list term flag.
   *
   * @return bool
   *   TRUE if the flag is set, FALSE otherwise.
   */
  public function getListTerm(): bool {
    return (bool) $this->configFactory->get('testmode.settings')->get('list_term');
  }

  /**
   * Set list term flag.
   *
   * @param bool $value
   *   Flag to set the value.
   *
   * @return \Drupal\testmode\Testmode
   *   Current class instance.
   */
  public function setListTerm(bool $value): Testmode {
    return $this->saveSetting('list_term', $value);
  }

  // phpcs:disable Drupal.Commenting.Deprecated.DeprecatedMissingSeeTag, Drupal.Semantics.FunctionTriggerError.TriggerErrorTextLayoutStrict -- No change record exists to link.

  /**
   * Set list term flag.
   *
   * @param bool $value
   *   Flag to set the value.
   *
   * @return \Drupal\testmode\Testmode
   *   Current class instance.
   *
   * @deprecated in testmode:2.9.0 and is removed from testmode:3.0.0. Use
   *   \Drupal\testmode\Testmode::setListTerm() instead.
   */
  public function setTermsList(bool $value): Testmode {
    @trigger_error('Testmode::setTermsList() is deprecated in testmode:2.9.0 and is removed from testmode:3.0.0. Use Testmode::setListTerm() instead.', E_USER_DEPRECATED);

    return $this->setListTerm($value);
  }

  // phpcs:enable

  /**
   * Get user views machine names.
   *
   * @return string[]
   *   Array of user views machine names.
   */
  public function getUserViews(): array {
    return $this->getList('views_user');
  }

  /**
   * Set user views machine names.
   *
   * @param string[]|string $value
   *   String delimited by a new line or an array.
   *
   * @return \Drupal\testmode\Testmode
   *   Current class instance.
   */
  public function setUserViews(array|string $value): Testmode {
    return $this->saveSetting('views_user', self::multilineToArray($value));
  }

  /**
   * Get node patterns.
   *
   * @return string[]
   *   Array of node patterns.
   */
  public function getNodePatterns(): array {
    return $this->getList('pattern_node');
  }

  /**
   * Set node patterns.
   *
   * @param string[]|string $value
   *   String delimited by a new line or an array.
   *
   * @return \Drupal\testmode\Testmode
   *   Current class instance.
   */
  public function setNodePatterns(array|string $value): Testmode {
    return $this->saveSetting('pattern_node', self::multilineToArray($value));
  }

  /**
   * Get term patterns.
   *
   * @return string[]
   *   Array of term patterns.
   */
  public function getTermPatterns(): array {
    return $this->getList('pattern_term');
  }

  /**
   * Set term patterns.
   *
   * @param string[]|string $value
   *   String delimited by a new line or an array.
   *
   * @return \Drupal\testmode\Testmode
   *   Current class instance.
   */
  public function setTermPatterns(array|string $value): Testmode {
    return $this->saveSetting('pattern_term', self::multilineToArray($value));
  }

  /**
   * Get user patterns.
   *
   * @return string[]
   *   Array of user patterns.
   */
  public function getUserPatterns(): array {
    return $this->getList('pattern_user');
  }

  /**
   * Set user patterns.
   *
   * @param string[]|string $value
   *   String delimited by a new line or an array.
   *
   * @return \Drupal\testmode\Testmode
   *   Current class instance.
   */
  public function setUserPatterns(array|string $value): Testmode {
    return $this->saveSetting('pattern_user', self::multilineToArray($value));
  }

  /**
   * Get the Search API item limit.
   *
   * A Search API view shows no items when its patterns match more items than
   * this limit.
   *
   * @return int
   *   The limit. 1000 when the setting is missing or is not a positive
   *   integer.
   */
  public function getSearchApiMaxItems(): int {
    $value = $this->configFactory->get('testmode.settings')->get('search_api_max_items');

    return is_int($value) && $value > 0 ? $value : 1000;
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

    return $this->saveSetting('search_api_max_items', $value);
  }

  /**
   * Gets a list setting.
   *
   * @param string $key
   *   The key under 'testmode.settings'.
   *
   * @return string[]
   *   The stored list, or an empty array when the value is not an array.
   */
  protected function getList(string $key): array {
    $value = $this->configFactory->get('testmode.settings')->get($key);

    return is_array($value) ? $value : [];
  }

  /**
   * Saves a setting.
   *
   * @param string $key
   *   The key under 'testmode.settings'.
   * @param mixed $value
   *   The value to save.
   *
   * @return \Drupal\testmode\Testmode
   *   Current class instance.
   */
  protected function saveSetting(string $key, mixed $value): Testmode {
    $this->configFactory->getEditable('testmode.settings')->set($key, $value)->save();

    // Views are filtered only in test mode, so only then do cached views
    // depend on the settings.
    if ($this->isTestMode()) {
      $this->invalidateCaches();
    }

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
