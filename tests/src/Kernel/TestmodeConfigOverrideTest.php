<?php

declare(strict_types=1);

namespace Drupal\Tests\testmode\Kernel;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests that Testmode respects $config[...] overrides from settings.php.
 *
 * @group Testmode
 */
#[Group('Testmode')]
#[RunTestsInSeparateProcesses]
class TestmodeConfigOverrideTest extends TestmodeKernelTestBase {

  /**
   * {@inheritdoc}
   *
   * @var string[]
   */
  protected static $modules = ['system', 'user', 'field', 'filter', 'text', 'node', 'taxonomy', 'testmode'];

  /**
   * Tests that the values of a filter reflect $config[...] overrides.
   *
   * @param string $entity_type_id
   *   The entity type ID of the filter.
   * @param string $name
   *   The overridden value: 'views', 'patterns', 'fields' or 'settings'.
   * @param mixed $override
   *   The value installed as the $GLOBALS['config'] override.
   * @param string $getter
   *   The filter method that returns the value.
   * @param mixed $expected_before
   *   The value before the override is installed.
   */
  #[DataProvider('dataProviderFilterOverride')]
  public function testFilterOverride(string $entity_type_id, string $name, mixed $override, string $getter, mixed $expected_before): void {
    $this->assertSame($expected_before, $this->testmode->getFilter($entity_type_id)?->{$getter}());

    $GLOBALS['config']['testmode.filter.' . $entity_type_id][$name] = $override;
    $this->resetFilters();

    $this->assertSame($override, $this->testmode->getFilter($entity_type_id)?->{$getter}());
  }

  /**
   * Data provider for testFilterOverride().
   *
   * @return array<string, array<int, mixed>>
   *   Test cases.
   */
  public static function dataProviderFilterOverride(): array {
    return [
      'node views' => ['node', 'views', ['content', 'my_view'], 'getViews', ['content']],
      'user patterns' => ['user', 'patterns', ['%qa%'], 'getPatterns', ['%example%']],
      'node fields' => ['node', 'fields', ['uuid'], 'getFields', []],
      'user fields' => ['user', 'fields', ['name'], 'getFields', ['mail']],
      'term settings' => ['taxonomy_term', 'settings', ['overview' => FALSE], 'getSettings', ['overview' => TRUE]],
    ];
  }

  /**
   * Tests that an override of a filter that is not stored has no effect.
   */
  public function testOverrideWithoutFilter(): void {
    $GLOBALS['config']['testmode.filter.media'] = ['id' => 'media', 'views' => ['media'], 'patterns' => ['[TEST%']];
    $this->resetFilters();

    $this->assertNull($this->testmode->getFilter('media'));
    $this->assertSame(['node', 'taxonomy_term', 'user'], array_keys($this->testmode->getFilters()));
  }

  /**
   * Tests that the Search API item limit reflects $config[...] overrides.
   */
  public function testSearchApiMaxItemsOverride(): void {
    $this->assertSame(100, $this->testmode->getSearchApiMaxItems());

    $GLOBALS['config']['testmode.settings']['search_api_max_items'] = 5;
    $this->container->get('config.factory')->reset('testmode.settings');

    $this->assertSame(5, $this->testmode->getSearchApiMaxItems());
  }

  /**
   * Clears the static caches, so the overrides are picked up.
   */
  protected function resetFilters(): void {
    $this->container->get('config.factory')->reset();
    $this->container->get('entity_type.manager')->getStorage('testmode_filter')->resetCache();
  }

}
