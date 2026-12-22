<?php

declare(strict_types=1);

namespace Drupal\Tests\testmode\Kernel;

use Drupal\Core\Cache\Cache;
use Drupal\testmode\ConfigOverride;
use Drupal\testmode\Testmode;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the config overrides that apply while test mode is on.
 *
 * @group Testmode
 */
#[Group('Testmode')]
#[RunTestsInSeparateProcesses]
class ConfigOverrideTest extends TestmodeKernelTestBase {

  /**
   * The overrides that most tests declare.
   */
  protected const OVERRIDES = [
    'system.site' => [
      'mail' => 'qa@example.com',
      'page' => ['front' => '/qa'],
    ],
    'system.maintenance' => [
      'message' => 'QA maintenance',
    ],
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $this->installConfig(['system']);

    $this->config('system.site')
      ->set('mail', 'site@example.com')
      ->set('slogan', 'Stored slogan')
      ->set('page.front', '/node')
      ->set('page.403', '/denied')
      ->save();
    $this->config('system.maintenance')->set('message', 'Stored maintenance')->save();
  }

  /**
   * Tests the values that config reads with overrides declared.
   *
   * @param bool $mode
   *   Whether test mode is on.
   * @param array<string, array<string, mixed>> $expected
   *   The expected values, keyed by config name, then by key.
   */
  #[DataProvider('dataProviderOverride')]
  public function testOverride(bool $mode, array $expected): void {
    $this->setSetting(ConfigOverride::SETTINGS_KEY, self::OVERRIDES);
    $this->testmode->toggleTestMode($mode);

    foreach ($expected as $name => $values) {
      foreach ($values as $key => $value) {
        $this->assertSame($value, $this->container->get('config.factory')->get($name)->get($key), sprintf('%s:%s', $name, $key));
      }
    }
  }

  /**
   * Data provider for testOverride().
   *
   * @return array<string, array<int, mixed>>
   *   Test cases.
   */
  public static function dataProviderOverride(): array {
    return [
      'test mode on' => [
        TRUE,
        [
          'system.site' => ['mail' => 'qa@example.com', 'page.front' => '/qa', 'page.403' => '/denied', 'slogan' => 'Stored slogan'],
          'system.maintenance' => ['message' => 'QA maintenance'],
          'system.performance' => ['css.preprocess' => TRUE],
        ],
      ],
      'test mode off' => [
        FALSE,
        [
          'system.site' => ['mail' => 'site@example.com', 'page.front' => '/node', 'page.403' => '/denied', 'slogan' => 'Stored slogan'],
          'system.maintenance' => ['message' => 'Stored maintenance'],
          'system.performance' => ['css.preprocess' => TRUE],
        ],
      ],
    ];
  }

  /**
   * Tests that a toggle changes the values within the same request.
   */
  public function testToggle(): void {
    $this->setSetting(ConfigOverride::SETTINGS_KEY, self::OVERRIDES);
    $config_factory = $this->container->get('config.factory');

    $this->assertSame('site@example.com', $config_factory->get('system.site')->get('mail'));

    $this->testmode->enableTestMode();
    $this->assertSame('qa@example.com', $config_factory->get('system.site')->get('mail'));

    $this->testmode->disableTestMode();
    $this->assertSame('site@example.com', $config_factory->get('system.site')->get('mail'));

    $this->testmode->enableTestMode();
    $this->assertSame('qa@example.com', $config_factory->get('system.site')->get('mail'));
  }

  /**
   * Tests that a mode change invalidates the cache tag of overridden config.
   *
   * @param bool $enable
   *   Whether to enable test mode.
   */
  #[DataProvider('dataProviderToggleInvalidatesConfigTag')]
  public function testToggleInvalidatesConfigTag(bool $enable): void {
    $this->testmode->toggleTestMode(!$enable);
    $cache = $this->container->get('cache.default');
    $cache->set('testmode_config_probe', TRUE, Cache::PERMANENT, [Testmode::CACHE_CONFIG]);

    $this->testmode->toggleTestMode($enable);

    $this->assertFalse($cache->get('testmode_config_probe'));
  }

  /**
   * Data provider for testToggleInvalidatesConfigTag().
   *
   * @return array<string, array<int, bool>>
   *   Test cases.
   */
  public static function dataProviderToggleInvalidatesConfigTag(): array {
    return [
      'enable' => [TRUE],
      'disable' => [FALSE],
    ];
  }

  /**
   * Tests the cache tags of overridden and other config.
   *
   * @param bool $mode
   *   Whether test mode is on.
   */
  #[DataProvider('dataProviderCacheTags')]
  public function testCacheTags(bool $mode): void {
    $this->setSetting(ConfigOverride::SETTINGS_KEY, self::OVERRIDES);
    $this->testmode->toggleTestMode($mode);
    $config_factory = $this->container->get('config.factory');

    $this->assertContains(Testmode::CACHE_CONFIG, $config_factory->get('system.site')->getCacheTags());
    $this->assertContains(Testmode::CACHE_CONFIG, $config_factory->get('system.maintenance')->getCacheTags());
    $this->assertNotContains(Testmode::CACHE_CONFIG, $config_factory->get('system.performance')->getCacheTags());
  }

  /**
   * Data provider for testCacheTags().
   *
   * @return array<string, array<int, bool>>
   *   Test cases.
   */
  public static function dataProviderCacheTags(): array {
    return [
      'test mode on' => [TRUE],
      'test mode off' => [FALSE],
    ];
  }

  /**
   * Tests that overridden values never reach active or exported config.
   */
  public function testNeverWritten(): void {
    $this->setSetting(ConfigOverride::SETTINGS_KEY, self::OVERRIDES);
    $this->testmode->enableTestMode();

    $this->assertSame('qa@example.com', $this->container->get('config.factory')->get('system.site')->get('mail'));
    $this->assertSame('site@example.com', $this->config('system.site')->get('mail'));
    $this->assertSame('site@example.com', $this->container->get('config.factory')->get('system.site')->getOriginal('mail', FALSE));

    $this->config('system.site')->set('slogan', 'New slogan')->save();

    foreach (['config.storage', 'config.storage.export'] as $service) {
      $data = $this->container->get($service)->read('system.site');
      $this->assertIsArray($data, $service);
      $this->assertSame('site@example.com', $data['mail'], $service);
      $this->assertSame('/node', $data['page']['front'], $service);
      $this->assertSame('New slogan', $data['slogan'], $service);
    }

    $this->assertSame('qa@example.com', $this->container->get('config.factory')->get('system.site')->get('mail'));
  }

  /**
   * Tests that a $config override in settings.php takes precedence.
   */
  public function testGlobalConfigTakesPrecedence(): void {
    $this->setSetting(ConfigOverride::SETTINGS_KEY, self::OVERRIDES);
    $GLOBALS['config']['system.site']['mail'] = 'global@example.com';
    $this->testmode->enableTestMode();

    $config = $this->container->get('config.factory')->get('system.site');
    $this->assertSame('global@example.com', $config->get('mail'));
    $this->assertSame('/qa', $config->get('page.front'));
  }

  /**
   * Tests that an override of config that does not exist stores nothing.
   */
  public function testMissingConfig(): void {
    $this->setSetting(ConfigOverride::SETTINGS_KEY, ['testmode.missing' => ['key' => 'value']]);
    $this->testmode->enableTestMode();

    $config = $this->container->get('config.factory')->get('testmode.missing');
    $this->assertTrue($config->isNew());
    $this->assertSame('value', $config->get('key'));
    $this->assertFalse($this->container->get('config.storage')->exists('testmode.missing'));
  }

  /**
   * Tests the overrides that the declared setting gives.
   *
   * @param mixed $setting
   *   The value of the setting.
   * @param array<string, array<int|string, mixed>> $expected
   *   The expected overrides.
   */
  #[DataProvider('dataProviderGetOverrides')]
  public function testGetOverrides(mixed $setting, array $expected): void {
    $this->setSetting(ConfigOverride::SETTINGS_KEY, $setting);
    $override = $this->service(ConfigOverride::class);

    $this->assertSame($expected, $override->getOverrides());

    $this->testmode->enableTestMode();
    $this->assertSame($expected, $override->loadOverrides(array_keys(self::OVERRIDES)));
    $this->assertSame($expected === [] ? 'testmode' : 'testmode_on', $override->getCacheSuffix());

    $this->testmode->disableTestMode();
    $this->assertSame([], $override->loadOverrides(array_keys(self::OVERRIDES)));
    $this->assertSame($expected === [] ? 'testmode' : 'testmode_off', $override->getCacheSuffix());
  }

  /**
   * Data provider for testGetOverrides().
   *
   * @return array<string, array<int, mixed>>
   *   Test cases.
   */
  public static function dataProviderGetOverrides(): array {
    return [
      'missing' => [NULL, []],
      'empty' => [[], []],
      'string' => ['system.site', []],
      'list' => [[['mail' => 'qa@example.com']], []],
      'empty name' => [['' => ['mail' => 'qa@example.com']], []],
      'scalar values' => [['system.site' => 'qa@example.com'], []],
      'valid and invalid' => [['system.site' => ['mail' => 'qa@example.com'], 'system.maintenance' => 'QA'], ['system.site' => ['mail' => 'qa@example.com']]],
      'valid' => [self::OVERRIDES, self::OVERRIDES],
    ];
  }

  /**
   * Tests that loadOverrides() returns only the requested names.
   */
  public function testLoadOverridesRequestedNames(): void {
    $this->setSetting(ConfigOverride::SETTINGS_KEY, self::OVERRIDES);
    $this->testmode->enableTestMode();
    $override = $this->service(ConfigOverride::class);

    $this->assertSame(['system.site' => self::OVERRIDES['system.site']], $override->loadOverrides(['system.site', 'system.performance']));
    $this->assertSame([], $override->loadOverrides(['system.performance']));
    $this->assertNull($override->createConfigObject('system.site'));
  }

}
