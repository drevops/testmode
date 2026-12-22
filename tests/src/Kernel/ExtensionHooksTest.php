<?php

declare(strict_types=1);

namespace Drupal\Tests\testmode\Kernel;

use Drupal\entity_test\Entity\EntityTest;
use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\testmode\FieldPathResolver;
use Drupal\testmode\FilterChecker;
use Drupal\testmode\FilterListings;
use Drupal\testmode\FilterQuery;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the hooks that Testmode invokes.
 *
 * @group Testmode
 */
#[Group('Testmode')]
#[RunTestsInSeparateProcesses]
class ExtensionHooksTest extends TestmodeKernelTestBase {

  /**
   * {@inheritdoc}
   *
   * @var string[]
   */
  protected static $modules = ['system', 'user', 'field', 'filter', 'text', 'taxonomy', 'entity_test', 'testmode', 'testmode_hooks_test'];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $this->installEntitySchema('user');
    $this->installEntitySchema('taxonomy_term');
    $this->installEntitySchema('entity_test');

    foreach ($this->testmode->getFilters() as $filter) {
      $filter->delete();
    }
  }

  /**
   * Tests that a mode change runs the hook once, after the mode is stored.
   */
  public function testModeChange(): void {
    $state = $this->container->get('state');

    $this->testmode->disableTestMode();
    $this->assertNull($state->get('testmode_hooks_test.mode_changes'), 'Disabling a disabled mode runs no hook.');

    $this->testmode->enableTestMode();
    $this->testmode->enableTestMode();
    $this->testmode->toggleTestMode(FALSE);

    $this->assertSame([
      ['enabled' => TRUE, 'stored' => TRUE],
      ['enabled' => FALSE, 'stored' => FALSE],
    ], $state->get('testmode_hooks_test.mode_changes'));
  }

  /**
   * Tests altering the filters of a view.
   *
   * @param string[]|null $filter_ids
   *   The IDs that the hook sets, or NULL to change nothing.
   * @param string[] $expected
   *   The IDs of the filters that apply.
   */
  #[DataProvider('dataProviderListingFilters')]
  public function testViewFilters(?array $filter_ids, array $expected): void {
    $conditions = [['name', 'LIKE', ['[TEST%']]];
    $this->saveFilter('applies', 'entity_test', $conditions, ['include' => ['listing']]);
    $this->saveFilter('other_view', 'entity_test', $conditions, ['include' => ['other']]);
    $this->saveFilter('disabled', 'entity_test', $conditions, ['status' => FALSE]);
    $this->saveFilter('other_type', 'user', [['mail', 'LIKE', ['%example%']]]);
    $this->container->get('state')->set('testmode_hooks_test.filter_ids', $filter_ids);

    $this->assertSame($expected, array_keys($this->service(FilterListings::class)->filtersForView('listing', 'entity_test')));
    $this->assertSame([['applies'], 'entity_test', 'listing'], $this->container->get('state')->get('testmode_hooks_test.listing'));
  }

  /**
   * Data provider for testViewFilters().
   *
   * @return array<string, array<int, string[]|null>>
   *   Test cases.
   */
  public static function dataProviderListingFilters(): array {
    return [
      'unchanged' => [NULL, ['applies']],
      'removed' => [[], []],
      'added' => [['other_view', 'applies'], ['applies', 'other_view']],
      'replaced' => [['other_view'], ['other_view']],
      'disabled filter ignored' => [['applies', 'disabled'], ['applies']],
      'filter of another entity type ignored' => [['applies', 'other_type'], ['applies']],
      'missing filter ignored' => [['missing'], []],
    ];
  }

  /**
   * Tests altering the filters of the terms overview page.
   */
  public function testTermsOverviewFilters(): void {
    $conditions = [['name', 'LIKE', ['[TEST%']]];
    $this->saveFilter('overview', 'taxonomy_term', $conditions, ['include' => [], 'terms_overview' => TRUE]);
    $this->saveFilter('views_only', 'taxonomy_term', $conditions);
    $this->container->get('state')->set('testmode_hooks_test.filter_ids', ['views_only']);

    $this->assertSame(['views_only'], array_keys($this->service(FilterListings::class)->filtersForTermsOverview()));
    $this->assertSame([['overview'], 'taxonomy_term', NULL], $this->container->get('state')->get('testmode_hooks_test.listing'));
  }

  /**
   * Tests that an altered kind sets the operators and the compared value.
   *
   * @param string $field_type
   *   The type of the field.
   * @param string $default_kind
   *   The kind without the hook.
   * @param string $kind
   *   The kind that the hook sets.
   * @param int|string $old
   *   A stored value before 2010.
   * @param int|string $new
   *   A stored value after 2010.
   */
  #[DataProvider('dataProviderFieldKind')]
  public function testFieldKind(string $field_type, string $default_kind, string $kind, int|string $old, int|string $new): void {
    FieldStorageConfig::create(['field_name' => 'field_time', 'entity_type' => 'entity_test', 'type' => $field_type])->save();
    FieldConfig::create(['field_name' => 'field_time', 'entity_type' => 'entity_test', 'bundle' => 'entity_test'])->save();
    EntityTest::create(['name' => 'Old', 'field_time' => $old])->save();
    EntityTest::create(['name' => 'New', 'field_time' => $new])->save();

    $filter = $this->saveFilter('time', 'entity_test', [['field_time', 'NEWER', ['2010-01-01 00:00:00 UTC']]]);
    $resolver = $this->service(FieldPathResolver::class);
    $checker = $this->service(FilterChecker::class);

    $this->assertSame($default_kind, $resolver->kind('entity_test', 'field_time'));
    $this->assertCount(1, $checker->errors($filter), 'The time operators do not apply to the default kind.');

    $this->container->get('state')->set('testmode_hooks_test.kinds', ['field_time.value' => $kind]);

    $this->assertSame($kind, $resolver->kind('entity_test', 'field_time'));
    $this->assertSame([], $checker->errors($filter));
    $this->assertSame(['New'], $this->service(FilterQuery::class)->preview($filter)['labels']);
  }

  /**
   * Data provider for testFieldKind().
   *
   * @return array<string, array<int, int|string>>
   *   Test cases.
   */
  public static function dataProviderFieldKind(): array {
    return [
      'timestamp in an integer field' => ['integer', 'number', 'timestamp', 946684800, 1577836800],
      // Both dates sort after a threshold in timestamp format, so only a
      // threshold in date format tells them apart.
      'date in a string field' => ['string', 'text', 'datetime', '2000-01-01T00:00:00', '2020-01-01T00:00:00'],
    ];
  }

  /**
   * Tests adding and removing the problems of a filter.
   */
  public function testFilterProblems(): void {
    $this->saveFilter('custom_rule', 'entity_test', [['name', 'LIKE', ['[TEST%']]]);
    $this->saveFilter('known_warning', 'entity_test', [['name', 'LIKE', ['[TEST%']]], ['include' => []]);
    $checker = $this->service(FilterChecker::class);

    $this->assertSame(['known_warning'], array_keys($checker->check()));

    $added = ['severity' => FilterChecker::WARNING, 'message' => 'A rule of the project.'];
    $this->container->get('state')->setMultiple([
      'testmode_hooks_test.hidden_problem' => 'The include list is empty, so the filter applies to no listing.',
      'testmode_hooks_test.added_problems' => ['custom_rule' => $added],
    ]);

    $this->assertSame(['custom_rule' => [$added]], $checker->check());
  }

  /**
   * Tests that testmode.api.php documents the hooks as they are implemented.
   */
  public function testApiDocumentation(): void {
    $path = $this->container->get('extension.list.module')->getPath('testmode') . '/testmode.api.php';
    $before = get_defined_functions()['user'];
    require_once $this->root . '/' . $path;
    $documented = array_values(array_diff(get_defined_functions()['user'], $before));
    sort($documented);

    $this->assertSame([
      'hook_testmode_field_kind_alter',
      'hook_testmode_filter_problems_alter',
      'hook_testmode_listing_filters_alter',
      'hook_testmode_mode_change',
    ], $documented);

    foreach ($documented as $function) {
      $this->assertTrue($this->container->get('module_handler')->hasImplementations(substr($function, strlen('hook_')), 'testmode_hooks_test'), $function . '() has a tested implementation.');
    }
  }

}
