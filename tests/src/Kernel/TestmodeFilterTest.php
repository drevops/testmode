<?php

declare(strict_types=1);

namespace Drupal\Tests\testmode\Kernel;

use Drupal\testmode\Entity\TestmodeFilter;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the Testmode filter config entity.
 *
 * @group Testmode
 */
#[Group('Testmode')]
#[RunTestsInSeparateProcesses]
class TestmodeFilterTest extends TestmodeKernelTestBase {

  /**
   * {@inheritdoc}
   *
   * @var string[]
   */
  protected static $modules = ['system', 'user', 'taxonomy', 'text', 'filter', 'testmode'];

  /**
   * Tests the getters and setters.
   */
  public function testSetters(): void {
    $filter = TestmodeFilter::create(['id' => 'test', 'label' => 'Test']);

    $this->assertSame('', $filter->getTargetEntityTypeId());
    $this->assertSame([], $filter->getInclude());
    $this->assertSame([], $filter->getExclude());
    $this->assertFalse($filter->includesTermsOverview());
    $this->assertSame([], $filter->getConditions());

    $filter
      ->setTargetEntityTypeId('taxonomy_term')
      ->setInclude("content\r\n\n media_* ")
      ->setExclude(['', 'media_library'])
      ->setTermsOverview(TRUE)
      ->setConditions([
        ['field' => ' name ', 'operator' => '=', 'values' => "a\n\nb\na"],
        ['values' => [1, '', 2]],
        ['field' => 'nid', 'operator' => 'BETWEEN', 'values' => ['5', '5']],
      ]);

    $this->assertSame('taxonomy_term', $filter->getTargetEntityTypeId());
    $this->assertSame(['content', 'media_*'], $filter->getInclude(), 'Lines are trimmed and empty lines dropped.');
    $this->assertSame(['media_library'], $filter->getExclude());
    $this->assertTrue($filter->includesTermsOverview());
    $this->assertSame([
      ['field' => 'name', 'operator' => '=', 'values' => ['a', 'b']],
      ['field' => '', 'operator' => 'LIKE', 'values' => ['1', '2']],
      ['field' => 'nid', 'operator' => 'BETWEEN', 'values' => ['5', '5']],
    ], $filter->getConditions(), 'Values are strings without duplicates, and a missing operator is LIKE.');
  }

  /**
   * Tests whether a filter applies to a view.
   *
   * @param string[] $include
   *   The include entries.
   * @param string[] $exclude
   *   The exclude entries.
   * @param string $view_id
   *   The view to check.
   * @param bool $expected
   *   Whether the filter applies.
   */
  #[DataProvider('dataProviderAppliesToView')]
  public function testAppliesToView(array $include, array $exclude, string $view_id, bool $expected): void {
    $filter = TestmodeFilter::create(['id' => 'test', 'label' => 'Test']);
    $filter->setInclude($include)->setExclude($exclude);

    $this->assertSame($expected, $filter->appliesToView($view_id));
  }

  /**
   * Data provider for testAppliesToView().
   *
   * @return array<string, array<int, mixed>>
   *   Test cases.
   */
  public static function dataProviderAppliesToView(): array {
    return [
      'exact name' => [['content'], [], 'content', TRUE],
      'other name' => [['content'], [], 'frontpage', FALSE],
      'prefix is not a match' => [['content'], [], 'content_recent', FALSE],
      'every view' => [['*'], [], 'frontpage', TRUE],
      'wildcard' => [['media_*'], [], 'media_library', TRUE],
      'wildcard without a match' => [['media_*'], [], 'content', FALSE],
      'excluded by name' => [['*'], ['frontpage'], 'frontpage', FALSE],
      'excluded by wildcard' => [['*'], ['media_*'], 'media_library', FALSE],
      'exclude wins over include' => [['content'], ['content'], 'content', FALSE],
      'exclude of another view' => [['*'], ['frontpage'], 'content', TRUE],
      'no include' => [[], [], 'content', FALSE],
    ];
  }

  /**
   * Tests that a filter depends on the module of its entity type.
   */
  public function testDependencies(): void {
    $this->installEntitySchema('user');
    $this->installEntitySchema('taxonomy_term');
    $this->installSchema('user', ['users_data']);

    $filter = $this->saveFilter('terms', 'taxonomy_term', [['name', 'LIKE', ['[TEST%']]]);
    $this->assertSame(['module' => ['taxonomy']], $filter->getDependencies());

    $this->container->get('module_installer')->uninstall(['taxonomy']);

    $this->assertNull(TestmodeFilter::load('terms'), 'Uninstalling the module of the entity type deletes the filter.');
  }

  /**
   * Tests the config schema of a filter.
   *
   * @param array<int, array<string, mixed>> $conditions
   *   The conditions to store.
   * @param bool $valid
   *   Whether the filter matches its schema.
   */
  #[DataProvider('dataProviderSchema')]
  public function testSchema(array $conditions, bool $valid): void {
    $filter = TestmodeFilter::create(['id' => 'test', 'label' => 'Test', 'entity_type' => 'user', 'conditions' => $conditions]);
    $filter->set('applies_to', ['include' => ['user_admin_people'], 'exclude' => [], 'terms_overview' => FALSE]);

    $violations = $filter->getTypedData()->validate();

    $this->assertSame($valid, $violations->count() === 0, (string) $violations);
  }

  /**
   * Data provider for testSchema().
   *
   * @return array<string, array<int, mixed>>
   *   Test cases.
   */
  public static function dataProviderSchema(): array {
    return [
      'valid' => [[['field' => 'mail', 'operator' => 'NOT LIKE', 'values' => ['%@example.com']]], TRUE],
      'unknown operator' => [[['field' => 'mail', 'operator' => 'REGEXP', 'values' => ['example']]], FALSE],
      'operator added in 3.x' => [[['field' => 'created', 'operator' => 'NEWER', 'values' => ['-1 hour']]], TRUE],
    ];
  }

}
