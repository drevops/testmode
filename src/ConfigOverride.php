<?php

declare(strict_types=1);

namespace Drupal\testmode;

use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Config\ConfigFactoryOverrideInterface;
use Drupal\Core\Config\StorableConfigBase;
use Drupal\Core\Config\StorageInterface;
use Drupal\Core\Site\Settings;
use Drupal\Core\State\StateInterface;

/**
 * Overrides configuration with the values from settings.php in test mode.
 *
 * The overrides are read from $settings['testmode_config_overrides'], keyed
 * by config name, with nested keys as in $config.
 *
 * The config factory collects its overrides when it is built, so this
 * service must not depend on the config factory, even indirectly.
 */
class ConfigOverride implements ConfigFactoryOverrideInterface {

  /**
   * The settings.php key that holds the overrides.
   */
  public const SETTINGS_KEY = 'testmode_config_overrides';

  public function __construct(
    protected StateInterface $state,
    protected ModeCacheGuard $cacheGuard,
  ) {
  }

  /**
   * Gets the declared overrides.
   *
   * @return array<string, array<int|string, mixed>>
   *   The overrides, keyed by config name. Entries without a non-empty string
   *   name or without an array of values are left out.
   */
  public function getOverrides(): array {
    $overrides = Settings::get(self::SETTINGS_KEY);

    if (!is_array($overrides)) {
      return [];
    }

    return array_filter($overrides, static fn(mixed $values, int|string $name): bool => is_string($name) && $name !== '' && is_array($values), ARRAY_FILTER_USE_BOTH);
  }

  /**
   * Gets the declared overrides as 1 entry per overridden value.
   *
   * @return list<array{config: string, key: string, value: mixed}>
   *   The config name, the key with nested keys joined by '.', and the value.
   *   A list or an empty array is 1 value.
   */
  public function getOverriddenValues(): array {
    $values = [];

    foreach ($this->getOverrides() as $name => $data) {
      foreach (self::flatten($data) as $key => $value) {
        $values[] = ['config' => $name, 'key' => $key, 'value' => $value];
      }
    }

    return $values;
  }

  /**
   * {@inheritdoc}
   *
   * @param string[] $names
   *   The config names.
   *
   * @return array<string, array<int|string, mixed>>
   *   The overrides of the given names, empty when test mode is off.
   */
  public function loadOverrides($names): array {
    $overrides = $this->getOverrides();

    if ($overrides === [] || !$this->isTestMode()) {
      return [];
    }

    return array_intersect_key($overrides, array_flip($names));
  }

  /**
   * {@inheritdoc}
   */
  public function getCacheSuffix(): string {
    // Sites without overrides skip the state read on every config load.
    if ($this->getOverrides() === []) {
      return 'testmode';
    }

    return $this->isTestMode() ? 'testmode_on' : 'testmode_off';
  }

  /**
   * {@inheritdoc}
   */
  public function createConfigObject($name, $collection = StorageInterface::DEFAULT_COLLECTION): ?StorableConfigBase {
    return NULL;
  }

  /**
   * {@inheritdoc}
   */
  public function getCacheableMetadata($name): CacheableMetadata {
    $metadata = new CacheableMetadata();

    // A toggle changes the value in either direction, so the tag is added
    // whatever the mode.
    if (array_key_exists($name, $this->getOverrides())) {
      $metadata->addCacheTags([Testmode::CACHE_CONFIG]);

      if (!$this->cacheGuard->protect()) {
        $metadata->setCacheMaxAge(0);
      }
    }

    return $metadata;
  }

  /**
   * Flattens nested override data into values keyed by dotted key.
   *
   * @param array<int|string, mixed> $data
   *   The override data of 1 config name.
   * @param string $prefix
   *   The dotted key of $data.
   *
   * @return array<string, mixed>
   *   The values, keyed by dotted key.
   */
  protected static function flatten(array $data, string $prefix = ''): array {
    $values = [];

    foreach ($data as $key => $value) {
      $path = $prefix . $key;

      if (is_array($value) && $value !== [] && !array_is_list($value)) {
        $values += self::flatten($value, $path . '.');
        continue;
      }

      $values[$path] = $value;
    }

    return $values;
  }

  /**
   * Checks whether test mode is on.
   *
   * @return bool
   *   TRUE when test mode is on.
   */
  protected function isTestMode(): bool {
    return (bool) $this->state->get(Testmode::STATE_ENABLED);
  }

}
