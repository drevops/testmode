<?php

declare(strict_types=1);

namespace Drupal\Tests\testmode\Kernel;

use Drupal\Core\Config\Schema\SchemaIncompleteException;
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
  protected static $modules = ['system', 'user', 'field', 'filter', 'text', 'node', 'taxonomy', 'testmode'];

  /**
   * Tests that the setters store trimmed, non-empty lines.
   */
  public function testSetters(): void {
    $filter = TestmodeFilter::create(['id' => 'media']);

    $filter->setViews("media\r\n\n  media_library  ")
      ->setPatterns(['[TEST%', ' ', '0'])
      ->setFields("name\nfield_*")
      ->setSetting('custom', TRUE);

    $this->assertSame(['media', 'media_library'], $filter->getViews());
    $this->assertSame(['[TEST%', '0'], $filter->getPatterns());
    $this->assertSame(['name', 'field_*'], $filter->getFields());
    $this->assertSame(['custom' => TRUE], $filter->getSettings());
    $this->assertTrue($filter->getSetting('custom'));
    $this->assertSame('fallback', $filter->getSetting('missing', 'fallback'));
  }

  /**
   * Tests which views a filter applies to.
   *
   * @param string[] $views
   *   The views of the filter.
   * @param string $view_id
   *   The view to check.
   * @param bool $expected
   *   Whether the filter applies to the view.
   */
  #[DataProvider('dataProviderAppliesToView')]
  public function testAppliesToView(array $views, string $view_id, bool $expected): void {
    $filter = TestmodeFilter::create(['id' => 'node', 'views' => $views]);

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
      'exact' => [['content'], 'content', TRUE],
      'other view' => [['content'], 'frontpage', FALSE],
      'prefix is not a match' => [['content'], 'content_moderation', FALSE],
      'wildcard suffix' => [['content_*'], 'content_moderation', TRUE],
      'wildcard prefix' => [['*_people'], 'user_admin_people', TRUE],
      'wildcard in the middle' => [['user_*_people'], 'user_admin_people', TRUE],
      'wildcard needs the rest to match' => [['media_*'], 'content', FALSE],
      'wildcard matches an empty string' => [['content*'], 'content', TRUE],
      'only wildcard' => [['*'], 'anything', TRUE],
      'regex characters are literal' => [['media.library'], 'media_library', FALSE],
      'no views' => [[], 'content', FALSE],
    ];
  }

  /**
   * Tests the label of a filter.
   */
  public function testLabel(): void {
    $this->assertSame('Content', TestmodeFilter::create(['id' => 'node'])->label());
    $this->assertSame('missing', TestmodeFilter::create(['id' => 'missing'])->label(), 'A filter of a missing entity type has its ID as label.');
  }

  /**
   * Tests that a filter depends on the module of its entity type.
   */
  public function testDependencies(): void {
    $this->setFilter('missing', ['patterns' => ['[TEST%']]);

    $this->assertSame(['module' => ['node']], $this->testmode->getFilter('node')?->getDependencies());
    $this->assertSame(['module' => ['taxonomy']], $this->testmode->getFilter('taxonomy_term')?->getDependencies());
    $this->assertSame([], $this->testmode->getFilter('missing')?->getDependencies(), 'A filter of a missing entity type has no dependency.');

    $this->installEntitySchema('user');
    $this->installEntitySchema('taxonomy_term');
    $this->installSchema('user', ['users_data']);
    $this->container->get('module_installer')->uninstall(['taxonomy']);

    $this->assertNull(\Drupal::entityTypeManager()->getStorage('testmode_filter')->load('taxonomy_term'), 'Uninstalling the module of the entity type deletes its filter.');
    $this->assertNotNull(\Drupal::entityTypeManager()->getStorage('testmode_filter')->load('node'));
  }

  /**
   * Tests the schema of the settings of each entity type.
   *
   * @param string $entity_type_id
   *   The entity type ID of the filter.
   * @param array<string, mixed> $settings
   *   The settings to save.
   * @param bool $valid
   *   Whether the schema accepts the settings.
   */
  #[DataProvider('dataProviderSettingsSchema')]
  public function testSettingsSchema(string $entity_type_id, array $settings, bool $valid): void {
    if (!$valid) {
      $this->expectException(SchemaIncompleteException::class);
    }

    $this->setFilter($entity_type_id, ['settings' => $settings]);

    $this->assertSame($settings + ($this->testmode->getFilter($entity_type_id)?->getSettings() ?? []), $this->testmode->getFilter($entity_type_id)?->getSettings());
  }

  /**
   * Data provider for testSettingsSchema().
   *
   * @return array<string, array<int, mixed>>
   *   Test cases.
   */
  public static function dataProviderSettingsSchema(): array {
    return [
      'term overview' => ['taxonomy_term', ['overview' => FALSE], TRUE],
      'no settings' => ['media', [], TRUE],
      'setting another type does not have' => ['media', ['overview' => TRUE], FALSE],
      'unknown term setting' => ['taxonomy_term', ['unknown' => TRUE], FALSE],
    ];
  }

}
