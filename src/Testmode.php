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

  /**
   * The settings keys and the matched field of the built-in entity types.
   *
   * These types keep their own settings keys. The 'entity_types' setting
   * holds every other entity type.
   */
  public const BUILT_IN_ENTITY_TYPES = [
    'node' => ['views' => 'views_node', 'patterns' => 'pattern_node', 'field' => 'title'],
    'taxonomy_term' => ['views' => 'views_term', 'patterns' => 'pattern_term', 'field' => 'name'],
    'user' => ['views' => 'views_user', 'patterns' => 'pattern_user', 'field' => 'mail'],
  ];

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
    return $this->getViews('node');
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
    return $this->setViews('node', $value);
  }

  /**
   * Get term views machine names.
   *
   * @return string[]
   *   Array of term views machine names.
   */
  public function getTermViews(): array {
    return $this->getViews('taxonomy_term');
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
    return $this->setViews('taxonomy_term', $value);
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
    return $this->getViews('user');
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
    return $this->setViews('user', $value);
  }

  /**
   * Get node patterns.
   *
   * @return string[]
   *   Array of node patterns.
   */
  public function getNodePatterns(): array {
    return $this->getPatterns('node');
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
    return $this->setPatterns('node', $value);
  }

  /**
   * Get term patterns.
   *
   * @return string[]
   *   Array of term patterns.
   */
  public function getTermPatterns(): array {
    return $this->getPatterns('taxonomy_term');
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
    return $this->setPatterns('taxonomy_term', $value);
  }

  /**
   * Get user patterns.
   *
   * @return string[]
   *   Array of user patterns.
   */
  public function getUserPatterns(): array {
    return $this->getPatterns('user');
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
    return $this->setPatterns('user', $value);
  }

  /**
   * Gets the IDs of the entity types that have settings.
   *
   * @return string[]
   *   The built-in entity types, then the entity types of the 'entity_types'
   *   setting in their stored order.
   */
  public function getEntityTypeIds(): array {
    $entity_types = $this->configFactory->get('testmode.settings')->get('entity_types');
    $ids = is_array($entity_types) ? array_map(strval(...), array_keys($entity_types)) : [];

    return array_values(array_unique(array_merge(array_keys(self::BUILT_IN_ENTITY_TYPES), $ids)));
  }

  /**
   * Gets the machine names of the views of an entity type.
   *
   * @param string $entity_type_id
   *   The entity type ID.
   *
   * @return string[]
   *   The view machine names.
   */
  public function getViews(string $entity_type_id): array {
    return $this->getList(self::settingKey($entity_type_id, 'views'));
  }

  /**
   * Sets the machine names of the views of an entity type.
   *
   * @param string $entity_type_id
   *   The entity type ID.
   * @param string[]|string $value
   *   String delimited by a new line or an array.
   *
   * @return \Drupal\testmode\Testmode
   *   Current class instance.
   */
  public function setViews(string $entity_type_id, array|string $value): Testmode {
    return $this->saveEntityTypeSetting($entity_type_id, 'views', self::multilineToArray($value));
  }

  /**
   * Gets the patterns of an entity type.
   *
   * @param string $entity_type_id
   *   The entity type ID.
   *
   * @return string[]
   *   The patterns.
   */
  public function getPatterns(string $entity_type_id): array {
    return $this->getList(self::settingKey($entity_type_id, 'patterns'));
  }

  /**
   * Sets the patterns of an entity type.
   *
   * @param string $entity_type_id
   *   The entity type ID.
   * @param string[]|string $value
   *   String delimited by a new line or an array.
   *
   * @return \Drupal\testmode\Testmode
   *   Current class instance.
   */
  public function setPatterns(string $entity_type_id, array|string $value): Testmode {
    return $this->saveEntityTypeSetting($entity_type_id, 'patterns', self::multilineToArray($value));
  }

  /**
   * Gets the field that the patterns of an entity type match.
   *
   * @param string $entity_type_id
   *   The entity type ID.
   *
   * @return string
   *   The field name. Empty when the patterns match the label field.
   */
  public function getField(string $entity_type_id): string {
    if (isset(self::BUILT_IN_ENTITY_TYPES[$entity_type_id])) {
      return self::BUILT_IN_ENTITY_TYPES[$entity_type_id]['field'];
    }

    $value = $this->configFactory->get('testmode.settings')->get(self::settingKey($entity_type_id, 'field'));

    return is_string($value) ? $value : '';
  }

  /**
   * Sets the field that the patterns of an entity type match.
   *
   * @param string $entity_type_id
   *   The entity type ID. Built-in entity types match a fixed field.
   * @param string $field
   *   The field name. Empty to match the label field.
   *
   * @return \Drupal\testmode\Testmode
   *   Current class instance.
   */
  public function setField(string $entity_type_id, string $field): Testmode {
    if (isset(self::BUILT_IN_ENTITY_TYPES[$entity_type_id])) {
      throw new \InvalidArgumentException(sprintf('The field of the built-in entity type "%s" cannot be changed.', $entity_type_id));
    }

    return $this->saveEntityTypeSetting($entity_type_id, 'field', trim($field));
  }

  /**
   * Gets the settings key of a value of an entity type.
   *
   * @param string $entity_type_id
   *   The entity type ID.
   * @param string $name
   *   The value: 'views', 'patterns' or 'field'.
   *
   * @return string
   *   The key under 'testmode.settings'.
   */
  protected static function settingKey(string $entity_type_id, string $name): string {
    return self::BUILT_IN_ENTITY_TYPES[$entity_type_id][$name] ?? sprintf('entity_types.%s.%s', $entity_type_id, $name);
  }

  /**
   * Saves a value of an entity type.
   *
   * An 'entity_types' entry without views, patterns or a field is removed.
   *
   * @param string $entity_type_id
   *   The entity type ID.
   * @param string $name
   *   The value: 'views', 'patterns' or 'field'.
   * @param string[]|string $value
   *   The value to save.
   *
   * @return \Drupal\testmode\Testmode
   *   Current class instance.
   */
  protected function saveEntityTypeSetting(string $entity_type_id, string $name, array|string $value): Testmode {
    if (isset(self::BUILT_IN_ENTITY_TYPES[$entity_type_id])) {
      return $this->saveSetting(self::settingKey($entity_type_id, $name), $value);
    }

    // Entity type IDs are machine names, so a dot would address a nested key.
    if (!preg_match('/^[a-z0-9_]+$/', $entity_type_id)) {
      throw new \InvalidArgumentException(sprintf('The entity type ID "%s" is not a machine name.', $entity_type_id));
    }

    $stored = $this->configFactory->getEditable('testmode.settings')->get('entity_types.' . $entity_type_id);
    $stored = is_array($stored) ? $stored : [];

    $entry = [
      'views' => is_array($stored['views'] ?? NULL) ? $stored['views'] : [],
      'patterns' => is_array($stored['patterns'] ?? NULL) ? $stored['patterns'] : [],
      'field' => is_string($stored['field'] ?? NULL) ? $stored['field'] : '',
    ];
    $entry[$name] = $value;

    $empty = $entry['views'] === [] && $entry['patterns'] === [] && $entry['field'] === '';

    return $this->saveSetting('entity_types.' . $entity_type_id, $empty ? NULL : $entry);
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

    return is_int($value) && $value > 0 ? $value : 100;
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
   * A value equal to the stored one is not saved.
   *
   * @param string $key
   *   The key under 'testmode.settings'.
   * @param mixed $value
   *   The value to save. NULL removes the key.
   *
   * @return \Drupal\testmode\Testmode
   *   Current class instance.
   */
  protected function saveSetting(string $key, mixed $value): Testmode {
    $config = $this->configFactory->getEditable('testmode.settings');

    if ($config->get($key) === $value) {
      return $this;
    }

    $value === NULL ? $config->clear($key) : $config->set($key, $value);
    $config->save();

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
