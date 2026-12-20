<?php

declare(strict_types=1);

namespace Drupal\Tests\testmode\Kernel;

use Drupal\testmode\Testmode;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the Testmode service and its settings.
 *
 * @group Testmode
 */
#[Group('Testmode')]
#[RunTestsInSeparateProcesses]
class TestmodeSettingsTest extends TestmodeKernelTestBase {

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
   * Tests that saving a setting invalidates cached views in test mode only.
   *
   * @param string $setter
   *   The Testmode setter.
   * @param array<int, mixed> $arguments
   *   The arguments of the setter.
   * @param bool $mode
   *   Whether test mode is enabled.
   */
  #[DataProvider('dataProviderSetterInvalidatesViews')]
  public function testSetterInvalidatesViews(string $setter, array $arguments, bool $mode): void {
    $this->testmode->toggleTestMode($mode);
    $cache = $this->setViewsCacheProbe();

    $this->testmode->{$setter}(...$arguments);

    $this->assertSame($mode, $cache->get('testmode_probe') === FALSE);
  }

  /**
   * Data provider for testSetterInvalidatesViews().
   *
   * @return array<string, array<int, mixed>>
   *   Test cases.
   */
  public static function dataProviderSetterInvalidatesViews(): array {
    $setters = [
      'setListTerm' => ['setListTerm', [FALSE]],
      'setSearchApiMaxItems' => ['setSearchApiMaxItems', [50]],
      'setViews, installed type' => ['setViews', ['taxonomy_term', ['view']]],
      'setViews, new type' => ['setViews', ['media', ['view']]],
      'setPatterns, installed type' => ['setPatterns', ['user', ['%@qa.test']]],
      'setPatterns, new type' => ['setPatterns', ['media', ['[QA%']]],
      'setField, installed type' => ['setField', ['node', 'uuid']],
      'setField, new type' => ['setField', ['media', 'name']],
    ];

    $cases = [];
    foreach ($setters as $name => [$setter, $arguments]) {
      $cases[$name . ', test mode'] = [$setter, $arguments, TRUE];
      $cases[$name . ', no test mode'] = [$setter, $arguments, FALSE];
    }

    return $cases;
  }

  /**
   * Tests that saving the stored value again changes nothing.
   *
   * @param string $setter
   *   The Testmode setter.
   * @param array<int, mixed> $arguments
   *   The arguments of the setter, which match the installed settings.
   */
  #[DataProvider('dataProviderUnchangedSettingNotSaved')]
  public function testUnchangedSettingNotSaved(string $setter, array $arguments): void {
    $this->testmode->enableTestMode();
    $cache = $this->setViewsCacheProbe();

    $this->assertSame($this->testmode, $this->testmode->{$setter}(...$arguments));

    $this->assertNotFalse($cache->get('testmode_probe'));
  }

  /**
   * Data provider for testUnchangedSettingNotSaved().
   *
   * @return array<string, array<int, mixed>>
   *   Test cases.
   */
  public static function dataProviderUnchangedSettingNotSaved(): array {
    return [
      'node views' => ['setViews', ['node', ['content']]],
      'list term' => ['setListTerm', [TRUE]],
      'user patterns' => ['setPatterns', ['user', "%example%\n"]],
      'user field' => ['setField', ['user', ' mail ']],
      'views of an entity type without settings' => ['setViews', ['media', []]],
      'field of an entity type without settings' => ['setField', ['media', ' ']],
    ];
  }

  /**
   * Tests the settings of an entity type.
   */
  public function testEntityTypeSettings(): void {
    $this->assertSame('', $this->testmode->getField('media'));
    $this->assertSame([], $this->testmode->getViews('media'));
    $this->assertSame([], $this->testmode->getPatterns('media'));

    $this->testmode->setViews('media', "media_library\n\nmedia");
    $this->testmode->setPatterns('media', ['[TEST%', ' ']);
    $this->testmode->setField('media', ' name ');
    $this->testmode->setPatterns('comment', '[TEST%');

    $this->assertSame(['media_library', 'media'], $this->testmode->getViews('media'));
    $this->assertSame(['[TEST%'], $this->testmode->getPatterns('media'));
    $this->assertSame('name', $this->testmode->getField('media'));
    $this->assertSame(['node', 'taxonomy_term', 'user', 'media', 'comment'], $this->testmode->getEntityTypeIds());
    $this->assertSame(['views' => ['media_library', 'media'], 'patterns' => ['[TEST%'], 'field' => 'name'], $this->config('testmode.settings')->get('entity_types.media'));
    $this->assertSame(['views' => [], 'patterns' => ['[TEST%'], 'field' => ''], $this->config('testmode.settings')->get('entity_types.comment'));

    $this->testmode->setViews('media', []);
    $this->testmode->setPatterns('media', '');
    $this->assertSame(['node', 'taxonomy_term', 'user', 'media', 'comment'], $this->testmode->getEntityTypeIds(), 'An entry with a field is kept.');

    $this->testmode->setField('media', '');
    $this->assertSame(['node', 'taxonomy_term', 'user', 'comment'], $this->testmode->getEntityTypeIds(), 'An entry without views, patterns or a field is removed.');

    $this->testmode->setViews('taxonomy_term', []);
    $this->testmode->setPatterns('taxonomy_term', []);
    $this->assertSame(['node', 'user', 'comment'], $this->testmode->getEntityTypeIds(), 'An installed entry is removed the same way.');
  }

  /**
   * Tests that a stored value of the wrong type reads as empty.
   */
  public function testInvalidEntityTypeValues(): void {
    $this->writeRawSettings(['entity_types' => ['media' => ['views' => 'media', 'patterns' => NULL, 'field' => ['name']]]]);

    $this->assertSame([], $this->testmode->getViews('media'));
    $this->assertSame([], $this->testmode->getPatterns('media'));
    $this->assertSame('', $this->testmode->getField('media'));

    $this->testmode->setPatterns('media', ['[TEST%']);

    $this->assertSame(['media' => ['views' => [], 'patterns' => ['[TEST%'], 'field' => '']], $this->config('testmode.settings')->get('entity_types'));

    $this->writeRawSettings(['entity_types' => ['media' => 'media']]);

    $this->testmode->setField('media', 'name');

    $this->assertSame(['media' => ['views' => [], 'patterns' => [], 'field' => 'name']], $this->config('testmode.settings')->get('entity_types'));

    $this->writeRawSettings(['entity_types' => 'media']);

    $this->assertSame([], $this->testmode->getEntityTypeIds());
  }

  /**
   * Tests that an entity type ID that is not a machine name is rejected.
   *
   * @param string $setter
   *   The Testmode setter.
   */
  #[DataProvider('dataProviderInvalidEntityTypeId')]
  public function testInvalidEntityTypeId(string $setter): void {
    $this->expectException(\InvalidArgumentException::class);
    $this->expectExceptionMessage('The entity type ID "media.views" is not a machine name.');

    $this->testmode->{$setter}('media.views', $setter === 'setField' ? 'name' : ['value']);
  }

  /**
   * Data provider for testInvalidEntityTypeId().
   *
   * @return array<string, array<int, string>>
   *   Test cases.
   */
  public static function dataProviderInvalidEntityTypeId(): array {
    return [
      'setViews' => ['setViews'],
      'setPatterns' => ['setPatterns'],
      'setField' => ['setField'],
    ];
  }

  /**
   * Tests that the update hook moves the node, term and user settings.
   *
   * @param array<string, mixed> $stored
   *   The stored settings before the update.
   * @param array<string, mixed> $expected
   *   The expected settings after the update.
   */
  #[DataProvider('dataProviderUpdateMovesSettings')]
  public function testUpdateMovesSettings(array $stored, array $expected): void {
    $this->writeRawSettings($stored, TRUE);

    $this->container->get('module_handler')->loadInclude('testmode', 'install');
    $this->assertSame('Moved the node, term and user settings of Testmode into the entity_types setting.', testmode_update_11001());

    $this->assertSame($expected, $this->config('testmode.settings')->getRawData());
  }

  /**
   * Data provider for testUpdateMovesSettings().
   *
   * @return array<string, array<int, mixed>>
   *   Test cases.
   */
  public static function dataProviderUpdateMovesSettings(): array {
    $legacy_defaults = [
      'views_node' => ['content'],
      'views_term' => [],
      'list_term' => TRUE,
      'views_user' => ['user_admin_people'],
      'pattern_node' => ['[TEST%'],
      'pattern_term' => ['[TEST%'],
      'pattern_user' => ['%example%'],
    ];

    $migrated_defaults = [
      'node' => ['views' => ['content'], 'patterns' => ['[TEST%'], 'field' => ''],
      'taxonomy_term' => ['views' => [], 'patterns' => ['[TEST%'], 'field' => ''],
      'user' => ['views' => ['user_admin_people'], 'patterns' => ['%example%'], 'field' => 'mail'],
    ];

    $media = ['media' => ['views' => ['media'], 'patterns' => ['[TEST%'], 'field' => '']];
    $node_patterns_only = ['node' => ['views' => [], 'patterns' => ['[TEST%'], 'field' => '']];

    return [
      '2.x defaults' => [
        $legacy_defaults,
        ['list_term' => TRUE, 'entity_types' => $migrated_defaults],
      ],
      'empty lists' => [
        ['views_node' => [], 'views_term' => [], 'list_term' => FALSE, 'views_user' => [], 'pattern_node' => [], 'pattern_term' => [], 'pattern_user' => []],
        ['list_term' => FALSE, 'entity_types' => ['user' => ['views' => [], 'patterns' => [], 'field' => 'mail']]],
      ],
      'other entity types kept after the built-in ones' => [
        $legacy_defaults + ['entity_types' => $media],
        ['list_term' => TRUE, 'entity_types' => $migrated_defaults + $media],
      ],
      'existing entry wins' => [
        $legacy_defaults + ['entity_types' => ['node' => ['views' => ['frontpage'], 'patterns' => [], 'field' => '']]],
        [
          'list_term' => TRUE,
          'entity_types' => [
            'taxonomy_term' => $migrated_defaults['taxonomy_term'],
            'user' => $migrated_defaults['user'],
            'node' => ['views' => ['frontpage'], 'patterns' => [], 'field' => ''],
          ],
        ],
      ],
      'already moved' => [
        ['list_term' => TRUE, 'entity_types' => $media],
        ['list_term' => TRUE, 'entity_types' => $media],
      ],
      'wrongly typed lists' => [
        ['views_node' => 'content', 'pattern_node' => ['a' => '[TEST%'], 'list_term' => TRUE],
        ['list_term' => TRUE, 'entity_types' => $node_patterns_only],
      ],
    ];
  }

  /**
   * Tests the installed settings.
   */
  public function testInstalledSettings(): void {
    $this->assertTrue($this->testmode->getListTerm());
    $this->assertSame(100, $this->testmode->getSearchApiMaxItems());
    $this->assertSame(['node', 'taxonomy_term', 'user'], $this->testmode->getEntityTypeIds());
    $this->assertSame(['content'], $this->testmode->getViews('node'));
    $this->assertSame(['[TEST%'], $this->testmode->getPatterns('node'));
    $this->assertSame('', $this->testmode->getField('node'));
    $this->assertSame([], $this->testmode->getViews('taxonomy_term'));
    $this->assertSame(['[TEST%'], $this->testmode->getPatterns('taxonomy_term'));
    $this->assertSame('', $this->testmode->getField('taxonomy_term'));
    $this->assertSame(['user_admin_people'], $this->testmode->getViews('user'));
    $this->assertSame(['%example%'], $this->testmode->getPatterns('user'));
    $this->assertSame('mail', $this->testmode->getField('user'));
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
   * Tests that a list keeps an entry of '0'.
   */
  public function testZeroEntryKept(): void {
    $this->testmode->setViews('node', "0\ncontent");

    $this->assertSame(['0', 'content'], $this->testmode->getViews('node'));
  }

  /**
   * Writes settings that the config schema does not allow.
   *
   * @param array<string, mixed> $values
   *   The values to write over the stored settings.
   * @param bool $replace
   *   TRUE to replace the stored settings instead.
   */
  protected function writeRawSettings(array $values, bool $replace = FALSE): void {
    $data = $replace ? $values : $values + $this->config('testmode.settings')->getRawData();

    $this->container->get('config.storage')->write('testmode.settings', $data);
    $this->container->get('config.factory')->reset('testmode.settings');
  }

}
