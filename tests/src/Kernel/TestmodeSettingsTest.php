<?php

declare(strict_types=1);

namespace Drupal\Tests\testmode\Kernel;

use Drupal\Core\Cache\Cache;
use Drupal\Core\State\State;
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
   * Tests that a request that ends after a mode change keeps the new mode.
   *
   * @param bool $enable
   *   Whether the change enables test mode.
   */
  #[DataProvider('dataProviderModeChangeSurvivesOpenRequest')]
  public function testModeChangeSurvivesOpenRequest(bool $enable): void {
    $this->testmode->toggleTestMode(!$enable);

    // Each request has a state service of its own, which writes the values it
    // read to the shared cache when the request ends.
    $cache = $this->container->get('cache.bootstrap');
    $create_state = fn(): State => new State($this->container->get('keyvalue'), $cache, $this->container->get('lock'));
    $cache->delete('state');
    $open_request = $create_state();
    $this->assertSame(!$enable, (bool) $open_request->get(Testmode::STATE_ENABLED));

    $this->testmode->toggleTestMode($enable);
    $open_request->destruct();

    $this->assertSame($enable, (bool) $create_state()->get(Testmode::STATE_ENABLED));
  }

  /**
   * Data provider for testModeChangeSurvivesOpenRequest().
   *
   * @return array<string, array<int, bool>>
   *   Test cases.
   */
  public static function dataProviderModeChangeSurvivesOpenRequest(): array {
    return [
      'enable' => [TRUE],
      'disable' => [FALSE],
    ];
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
      'save filter' => $this->saveFilter('test', 'node', [['title', 'LIKE', ['[TEST%']]]),
      'delete filter' => $this->testmode->getFilter('node_title')?->delete(),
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

    $this->assertSame([
      'node_title' => ['Test content', 'node', ['content'], FALSE, [['field' => 'title', 'operator' => 'LIKE', 'values' => ['[TEST%']]], TRUE],
      'taxonomy_term_name' => ['Test terms', 'taxonomy_term', [], TRUE, [['field' => 'name', 'operator' => 'LIKE', 'values' => ['[TEST%']]], TRUE],
      'user_mail' => ['Test users', 'user', ['user_admin_people'], FALSE, [['field' => 'mail', 'operator' => 'LIKE', 'values' => ['%example%']]], TRUE],
    ], $this->filterSummaries());
  }

  /**
   * Tests loading filters.
   */
  public function testFilters(): void {
    $this->saveFilter('media_names', 'node', [['title', 'LIKE', ['[TEST%']]]);
    $this->saveFilter('comments', 'node', [['title', 'LIKE', ['[TEST%']]]);

    $this->assertSame(['comments', 'media_names', 'node_title', 'taxonomy_term_name', 'user_mail'], array_keys($this->testmode->getFilters()), 'The filters are sorted by ID.');
    $this->assertSame('node', $this->testmode->getFilter('media_names')?->getTargetEntityTypeId());
    $this->assertNull($this->testmode->getFilter('missing'));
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
   * @param array<string, array<int, mixed>> $expected
   *   The expected filters, keyed by ID, as returned by filterSummaries().
   * @param string $expected_message
   *   The expected message of the update.
   */
  #[DataProvider('dataProviderPostUpdateFilters')]
  public function testPostUpdateFilters(array $stored, array $existing, array $expected, string $expected_message): void {
    foreach (array_diff(array_keys($this->testmode->getFilters()), $existing) as $id) {
      $this->testmode->getFilter((string) $id)?->delete();
    }

    if (in_array('node_title', $existing, TRUE)) {
      $this->saveFilter('node_title', 'node', [['title', 'LIKE', ['[KEEP%']]], ['include' => ['frontpage'], 'label' => 'Kept']);
    }

    // The 2.x keys are not in the 3.x schema, so they are written to storage.
    $this->container->get('config.storage')->write('testmode.settings', $stored + ['search_api_max_items' => 100]);
    $this->container->get('config.factory')->reset('testmode.settings');

    $this->container->get('module_handler')->loadInclude('testmode', 'php', 'testmode.post_update');
    $this->assertSame($expected_message, testmode_post_update_filters());

    $this->assertSame(['search_api_max_items' => 100], array_diff_key($this->config('testmode.settings')->getRawData(), ['_core' => TRUE]), 'Only the 3.x settings remain.');
    $this->assertSame($expected, $this->filterSummaries());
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

    $node = ['Test content', 'node', ['content'], FALSE, [['field' => 'title', 'operator' => 'LIKE', 'values' => ['[TEST%']]], TRUE];
    $term = ['Test terms', 'taxonomy_term', [], TRUE, [['field' => 'name', 'operator' => 'LIKE', 'values' => ['[TEST%']]], TRUE];
    $user = ['Test users', 'user', ['user_admin_people'], FALSE, [['field' => 'mail', 'operator' => 'LIKE', 'values' => ['%example%']]], TRUE];

    return [
      '2.x defaults' => [
        $legacy_defaults,
        [],
        ['node_title' => $node, 'taxonomy_term_name' => $term, 'user_mail' => $user],
        'Moved the 2.x settings of Testmode into the filters: node_title, taxonomy_term_name, user_mail.',
      ],
      'custom lists, terms overview off' => [
        ['views_node' => ['content', 'frontpage'], 'pattern_node' => ['[QA%', '[TEST%'], 'views_term' => ['taxonomy_term'], 'pattern_term' => ['[TEST%'], 'list_term' => FALSE],
        [],
        [
          'node_title' => ['Test content', 'node', ['content', 'frontpage'], FALSE, [['field' => 'title', 'operator' => 'LIKE', 'values' => ['[QA%', '[TEST%']]], TRUE],
          'taxonomy_term_name' => ['Test terms', 'taxonomy_term', ['taxonomy_term'], FALSE, [['field' => 'name', 'operator' => 'LIKE', 'values' => ['[TEST%']]], TRUE],
        ],
        'Moved the 2.x settings of Testmode into the filters: node_title, taxonomy_term_name.',
      ],
      'no patterns' => [
        ['views_node' => ['content'], 'pattern_node' => []],
        [],
        ['node_title' => ['Test content', 'node', ['content'], FALSE, [['field' => 'title', 'operator' => 'LIKE', 'values' => []]], FALSE]],
        'Moved the 2.x settings of Testmode into the filters: node_title.',
      ],
      'blank patterns' => [
        ['views_node' => ['content'], 'pattern_node' => ['', ' ']],
        [],
        ['node_title' => ['Test content', 'node', ['content'], FALSE, [['field' => 'title', 'operator' => 'LIKE', 'values' => []]], FALSE]],
        'Moved the 2.x settings of Testmode into the filters: node_title.',
      ],
      'existing filter kept' => [
        $legacy_defaults,
        ['node_title'],
        [
          'node_title' => ['Kept', 'node', ['frontpage'], FALSE, [['field' => 'title', 'operator' => 'LIKE', 'values' => ['[KEEP%']]], TRUE],
          'taxonomy_term_name' => $term,
          'user_mail' => $user,
        ],
        'Moved the 2.x settings of Testmode into the filters: taxonomy_term_name, user_mail.',
      ],
      'no 2.x settings' => [
        [],
        ['node_title', 'taxonomy_term_name', 'user_mail'],
        [
          'node_title' => ['Kept', 'node', ['frontpage'], FALSE, [['field' => 'title', 'operator' => 'LIKE', 'values' => ['[KEEP%']]], TRUE],
          'taxonomy_term_name' => $term,
          'user_mail' => $user,
        ],
        'Removed the 2.x settings of Testmode. No filter was created.',
      ],
      'wrongly typed lists' => [
        ['views_node' => 'content', 'pattern_node' => ['a' => '[TEST%']],
        [],
        ['node_title' => ['Test content', 'node', [], FALSE, [['field' => 'title', 'operator' => 'LIKE', 'values' => ['[TEST%']]], TRUE]],
        'Moved the 2.x settings of Testmode into the filters: node_title.',
      ],
    ];
  }

  /**
   * Tests that an include list keeps an entry of '0'.
   */
  public function testZeroEntryKept(): void {
    $filter = $this->saveFilter('test', 'node', [['title', 'LIKE', ['[TEST%']]], ['include' => "0\ncontent"]);

    $this->assertSame(['0', 'content'], $filter->getInclude());
  }

  /**
   * Summarizes the saved filters.
   *
   * @return array<string, array<int, mixed>>
   *   The label, entity type, include list, terms overview option, conditions
   *   and status of each filter, keyed by ID.
   */
  protected function filterSummaries(): array {
    $summaries = [];

    foreach ($this->testmode->getFilters() as $id => $filter) {
      $summaries[$id] = [(string) $filter->label(), $filter->getTargetEntityTypeId(), $filter->getInclude(), $filter->includesTermsOverview(), $filter->getConditions(), $filter->status()];
    }

    return $summaries;
  }

}
