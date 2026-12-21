<?php

declare(strict_types=1);

namespace Drupal\Tests\testmode\Kernel;

use Drupal\Core\Cache\Cache;
use Drupal\testmode\Testmode;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the Testmode service, its settings and the post updates.
 *
 * @group Testmode
 */
#[Group('Testmode')]
#[RunTestsInSeparateProcesses]
class TestmodeSettingsTest extends TestmodeKernelTestBase {

  /**
   * {@inheritdoc}
   *
   * @var string[]
   */
  protected static $modules = ['system', 'user', 'field', 'filter', 'text', 'node', 'taxonomy', 'testmode'];

  /**
   * Tests that getInstance() returns the service of the current container.
   */
  public function testGetInstanceFollowsContainer(): void {
    $this->assertSame($this->testmode, Testmode::getInstance());

    $this->container->get('kernel')->rebuildContainer();

    $instance = Testmode::getInstance();
    $this->assertSame(\Drupal::getContainer()->get(Testmode::class), $instance);
    $this->assertNotSame($this->testmode, $instance);
  }

  /**
   * Tests that invalidateCaches() invalidates cached views.
   */
  public function testInvalidateCaches(): void {
    $cache = $this->setViewsCacheProbe();

    $this->assertSame($this->testmode, $this->testmode->invalidateCaches());
    $this->assertFalse($cache->get('testmode_probe'));
  }

  /**
   * Tests that a mode change invalidates cached views, and a no-op does not.
   *
   * @param bool $initial
   *   Whether test mode is enabled before the change.
   * @param bool $enable
   *   Whether to enable test mode.
   */
  #[DataProvider('dataProviderModeChangeInvalidatesViews')]
  public function testModeChangeInvalidatesViews(bool $initial, bool $enable): void {
    $this->testmode->toggleTestMode($initial);
    $cache = $this->setViewsCacheProbe();

    $this->testmode->toggleTestMode($enable);

    $this->assertSame($enable, $this->testmode->isTestMode());
    $this->assertSame($initial !== $enable, $cache->get('testmode_probe') === FALSE);
  }

  /**
   * Data provider for testModeChangeInvalidatesViews().
   *
   * @return array<string, array<int, bool>>
   *   Test cases.
   */
  public static function dataProviderModeChangeInvalidatesViews(): array {
    return [
      'enable' => [FALSE, TRUE],
      'disable' => [TRUE, FALSE],
      'enable, already enabled' => [TRUE, TRUE],
      'disable, already disabled' => [FALSE, FALSE],
    ];
  }

  /**
   * Tests that saving filters and settings invalidates the cache tags of views.
   *
   * @param string $tag
   *   The cache tag that every view carries.
   * @param string $change
   *   The change: 'save filter', 'delete filter' or 'save settings'.
   */
  #[DataProvider('dataProviderChangeInvalidatesViewTags')]
  public function testChangeInvalidatesViewTags(string $tag, string $change): void {
    $cache = $this->container->get('cache.default');
    $cache->set('testmode_probe', TRUE, Cache::PERMANENT, [$tag]);

    match ($change) {
      'save filter' => $this->setFilter('media', ['patterns' => ['[TEST%']]),
      'delete filter' => $this->testmode->getFilter('node')?->delete(),
      'save settings' => $this->testmode->setSearchApiMaxItems(50),
      default => throw new \InvalidArgumentException(sprintf('Unknown change "%s".', $change)),
    };

    $this->assertFalse($cache->get('testmode_probe'));
  }

  /**
   * Data provider for testChangeInvalidatesViewTags().
   *
   * @return array<string, array<int, string>>
   *   Test cases.
   */
  public static function dataProviderChangeInvalidatesViewTags(): array {
    return [
      'save filter' => ['config:testmode_filter_list', 'save filter'],
      'delete filter' => ['config:testmode_filter_list', 'delete filter'],
      'save settings' => ['config:testmode.settings', 'save settings'],
    ];
  }

  /**
   * Tests the installed settings and filters.
   */
  public function testInstalledFilters(): void {
    $this->assertSame(100, $this->testmode->getSearchApiMaxItems());

    $filters = $this->testmode->getFilters();
    $this->assertSame(['node', 'taxonomy_term', 'user'], array_keys($filters));

    $this->assertSame(['content'], $filters['node']->getViews());
    $this->assertSame(['[TEST%'], $filters['node']->getPatterns());
    $this->assertSame([], $filters['node']->getFields());

    $this->assertSame([], $filters['taxonomy_term']->getViews());
    $this->assertSame(['[TEST%'], $filters['taxonomy_term']->getPatterns());
    $this->assertTrue($filters['taxonomy_term']->getSetting('overview'));

    $this->assertSame(['user_admin_people'], $filters['user']->getViews());
    $this->assertSame(['%example%'], $filters['user']->getPatterns());
    $this->assertSame(['mail'], $filters['user']->getFields());
  }

  /**
   * Tests loading and creating filters.
   */
  public function testFilters(): void {
    $this->setFilter('media', ['views' => ['media']]);
    $this->setFilter('comment', ['views' => ['comment']]);

    $this->assertSame(['comment', 'media', 'node', 'taxonomy_term', 'user'], array_keys($this->testmode->getFilters()), 'The filters are sorted by ID.');
    $this->assertSame(['media'], $this->testmode->getFilter('media')?->getViews());
    $this->assertNull($this->testmode->getFilter('missing'));

    $existing = $this->testmode->getOrCreateFilter('media');
    $this->assertFalse($existing->isNew());

    $new = $this->testmode->getOrCreateFilter('file');
    $this->assertTrue($new->isNew());
    $this->assertSame('file', $new->id());
    $this->assertNull($this->testmode->getFilter('file'), 'A created filter is not saved.');
  }

  /**
   * Tests the Search API item limit that the getter returns.
   *
   * @param mixed $stored
   *   The value stored in the 'search_api_max_items' setting.
   * @param int $expected
   *   The expected limit.
   */
  #[DataProvider('dataProviderGetSearchApiMaxItems')]
  public function testGetSearchApiMaxItems(mixed $stored, int $expected): void {
    $this->config('testmode.settings')->set('search_api_max_items', $stored)->save();

    $this->assertSame($expected, $this->testmode->getSearchApiMaxItems());
  }

  /**
   * Data provider for testGetSearchApiMaxItems().
   *
   * @return array<string, array<int, mixed>>
   *   Test cases.
   */
  public static function dataProviderGetSearchApiMaxItems(): array {
    return [
      'stored limit' => [50, 50],
      'missing' => [NULL, 100],
      'zero' => [0, 100],
    ];
  }

  /**
   * Tests that a Search API item limit below 1 is rejected.
   */
  public function testSetSearchApiMaxItemsRejectsZero(): void {
    $this->expectException(\InvalidArgumentException::class);
    $this->expectExceptionMessage('The Search API item limit must be 1 or more, 0 given.');

    $this->testmode->setSearchApiMaxItems(0);
  }

  /**
   * Tests that the post update adds a missing Search API item limit only.
   *
   * @param int|null $stored
   *   The stored limit, NULL when the setting is missing.
   * @param int $expected
   *   The expected limit after the post update.
   */
  #[DataProvider('dataProviderPostUpdateSearchApiMaxItems')]
  public function testPostUpdateSearchApiMaxItems(?int $stored, int $expected): void {
    $this->config('testmode.settings')->set('search_api_max_items', $stored)->save();

    $this->container->get('module_handler')->loadInclude('testmode', 'php', 'testmode.post_update');
    testmode_post_update_search_api_max_items();

    $this->assertSame($expected, $this->config('testmode.settings')->get('search_api_max_items'));
  }

  /**
   * Data provider for testPostUpdateSearchApiMaxItems().
   *
   * @return array<string, array<int, int|null>>
   *   Test cases.
   */
  public static function dataProviderPostUpdateSearchApiMaxItems(): array {
    return [
      'missing' => [NULL, 100],
      'already set' => [50, 50],
    ];
  }

  /**
   * Tests that the post update moves the 2.x settings into filters.
   *
   * @param array<string, mixed> $stored
   *   The 2.x settings.
   * @param string[] $existing
   *   The IDs of the filters that exist before the update.
   * @param array<string, array<string, mixed>> $expected
   *   The expected filters, keyed by ID, with their views, patterns, fields
   *   and settings.
   * @param string $expected_message
   *   The expected message of the update.
   * @param array<string, array<string, mixed>> $existing_values
   *   Values to save on the existing filters before the update, keyed by ID.
   */
  #[DataProvider('dataProviderPostUpdateFilters')]
  public function testPostUpdateFilters(array $stored, array $existing, array $expected, string $expected_message, array $existing_values = []): void {
    foreach (array_diff(array_keys($this->testmode->getFilters()), $existing) as $entity_type_id) {
      $this->testmode->getFilter($entity_type_id)?->delete();
    }

    foreach ($existing_values as $entity_type_id => $values) {
      $this->setFilter($entity_type_id, $values);
    }

    // The 2.x keys are not in the 3.x schema, so they are written to storage.
    $this->container->get('config.storage')->write('testmode.settings', $stored + ['search_api_max_items' => 100]);
    $this->container->get('config.factory')->reset('testmode.settings');

    $this->container->get('module_handler')->loadInclude('testmode', 'php', 'testmode.post_update');
    $this->assertSame($expected_message, testmode_post_update_filters());

    $this->assertSame(['search_api_max_items' => 100], array_diff_key($this->config('testmode.settings')->getRawData(), ['_core' => TRUE]), 'Only the 3.x settings remain.');

    $filters = [];
    foreach ($this->testmode->getFilters() as $entity_type_id => $filter) {
      $filters[$entity_type_id] = ['views' => $filter->getViews(), 'patterns' => $filter->getPatterns(), 'fields' => $filter->getFields(), 'settings' => $filter->getSettings()];
    }
    $this->assertSame($expected, $filters);
  }

  /**
   * Data provider for testPostUpdateFilters().
   *
   * @return array<string, array<int, mixed>>
   *   Test cases.
   */
  public static function dataProviderPostUpdateFilters(): array {
    $legacy_defaults = [
      'views_node' => ['content'],
      'views_term' => [],
      'list_term' => TRUE,
      'views_user' => ['user_admin_people'],
      'pattern_node' => ['[TEST%'],
      'pattern_term' => ['[TEST%'],
      'pattern_user' => ['%example%'],
    ];

    $node = ['views' => ['content'], 'patterns' => ['[TEST%'], 'fields' => [], 'settings' => []];
    $term = ['views' => [], 'patterns' => ['[TEST%'], 'fields' => [], 'settings' => ['overview' => TRUE]];
    $user = ['views' => ['user_admin_people'], 'patterns' => ['%example%'], 'fields' => ['mail'], 'settings' => []];

    return [
      '2.x defaults' => [
        $legacy_defaults,
        [],
        ['node' => $node, 'taxonomy_term' => $term, 'user' => $user],
        'Moved the 2.x settings of Testmode into the filters of: node, taxonomy_term, user.',
      ],
      'empty lists, terms overview off' => [
        ['views_node' => [], 'views_term' => [], 'list_term' => FALSE, 'views_user' => [], 'pattern_node' => [], 'pattern_term' => [], 'pattern_user' => []],
        [],
        [],
        'Removed the 2.x settings of Testmode. No filter was created.',
      ],
      'empty lists, terms overview on' => [
        ['views_term' => [], 'pattern_term' => [], 'list_term' => TRUE],
        [],
        ['taxonomy_term' => ['views' => [], 'patterns' => [], 'fields' => [], 'settings' => ['overview' => TRUE]]],
        'Moved the 2.x settings of Testmode into the filters of: taxonomy_term.',
      ],
      'existing filter kept' => [
        $legacy_defaults,
        ['node'],
        ['node' => ['views' => ['frontpage'], 'patterns' => ['[KEEP%'], 'fields' => [], 'settings' => []], 'taxonomy_term' => $term, 'user' => $user],
        'Moved the 2.x settings of Testmode into the filters of: taxonomy_term, user.',
        ['node' => ['views' => ['frontpage'], 'patterns' => ['[KEEP%']]],
      ],
      'no 2.x settings' => [
        [],
        ['node', 'taxonomy_term', 'user'],
        ['node' => $node, 'taxonomy_term' => $term, 'user' => $user],
        'Removed the 2.x settings of Testmode. No filter was created.',
      ],
      'wrongly typed lists' => [
        ['views_node' => 'content', 'pattern_node' => ['a' => '[TEST%']],
        [],
        ['node' => ['views' => [], 'patterns' => ['[TEST%'], 'fields' => [], 'settings' => []]],
        'Moved the 2.x settings of Testmode into the filters of: node.',
      ],
    ];
  }

  /**
   * Tests that a list keeps an entry of '0'.
   */
  public function testZeroEntryKept(): void {
    $this->setFilter('node', ['views' => "0\ncontent"]);

    $this->assertSame(['0', 'content'], $this->testmode->getFilter('node')?->getViews());
  }

}
