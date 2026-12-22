<?php

declare(strict_types=1);

namespace Drupal\Tests\testmode\Kernel;

use Drupal\Component\Utility\NestedArray;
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
   * @param string $id
   *   The filter ID.
   * @param string[] $parents
   *   The keys of the overridden value.
   * @param mixed $override
   *   The value installed as the $GLOBALS['config'] override.
   * @param string $getter
   *   The filter method that returns the value.
   * @param mixed $expected_before
   *   The value before the override is installed.
   */
  #[DataProvider('dataProviderFilterOverride')]
  public function testFilterOverride(string $id, array $parents, mixed $override, string $getter, mixed $expected_before): void {
    $this->assertSame($expected_before, $this->testmode->getFilter($id)?->{$getter}());

    $GLOBALS['config']['testmode.filter.' . $id] ??= [];
    NestedArray::setValue($GLOBALS['config']['testmode.filter.' . $id], $parents, $override);
    $this->resetFilters();

    $this->assertSame($override, $this->testmode->getFilter($id)?->{$getter}());
  }

  /**
   * Data provider for testFilterOverride().
   *
   * @return array<string, array<int, mixed>>
   *   Test cases.
   */
  public static function dataProviderFilterOverride(): array {
    return [
      'include' => ['node_title', ['applies_to', 'include'], ['content', 'my_view'], 'getInclude', ['content']],
      'exclude' => ['node_title', ['applies_to', 'exclude'], ['frontpage'], 'getExclude', []],
      'terms overview' => ['taxonomy_term_name', ['applies_to', 'terms_overview'], FALSE, 'includesTermsOverview', TRUE],
      'conditions' => [
        'user_mail',
        ['conditions'],
        [['field' => 'mail', 'operator' => 'LIKE', 'values' => ['%qa%']]],
        'getConditions',
        [['field' => 'mail', 'operator' => 'LIKE', 'values' => ['%example%']]],
      ],
      'status' => ['node_title', ['status'], FALSE, 'status', TRUE],
    ];
  }

  /**
   * Tests that an override of a filter that is not stored has no effect.
   */
  public function testOverrideWithoutFilter(): void {
    $GLOBALS['config']['testmode.filter.extra'] = ['id' => 'extra', 'entity_type' => 'node', 'applies_to' => ['include' => ['*']]];
    $this->resetFilters();

    $this->assertNull($this->testmode->getFilter('extra'));
    $this->assertSame(['node_title', 'taxonomy_term_name', 'user_mail'], array_keys($this->testmode->getFilters()));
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
