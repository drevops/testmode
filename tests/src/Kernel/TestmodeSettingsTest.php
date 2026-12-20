<?php

declare(strict_types=1);

namespace Drupal\Tests\testmode\Kernel;

use Drupal\testmode\Testmode;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\IgnoreDeprecations;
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
   * Tests that the deprecated invalidateCahes() invalidates cached views.
   */
  #[IgnoreDeprecations]
  public function testInvalidateCahesDeprecated(): void {
    $this->expectUserDeprecationMessage('Testmode::invalidateCahes() is deprecated in testmode:2.9.0 and is removed from testmode:3.0.0. Use Testmode::invalidateCaches() instead.');

    $cache = $this->setViewsCacheProbe();

    $this->assertSame($this->testmode, $this->testmode->invalidateCahes());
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
      'setNodeViews' => ['setNodeViews', [['view']]],
      'setTermViews' => ['setTermViews', [['view']]],
      'setListTerm' => ['setListTerm', [FALSE]],
      'setUserViews' => ['setUserViews', [['view']]],
      'setNodePatterns' => ['setNodePatterns', [['[QA%']]],
      'setTermPatterns' => ['setTermPatterns', [['[QA%']]],
      'setUserPatterns' => ['setUserPatterns', [['%@qa.test']]],
      'setSearchApiMaxItems' => ['setSearchApiMaxItems', [50]],
      'setViews, built-in' => ['setViews', ['taxonomy_term', ['view']]],
      'setViews, other' => ['setViews', ['media', ['view']]],
      'setPatterns, built-in' => ['setPatterns', ['user', ['%@qa.test']]],
      'setPatterns, other' => ['setPatterns', ['media', ['[QA%']]],
      'setField' => ['setField', ['media', 'name']],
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
      'node views' => ['setNodeViews', [['content']]],
      'list term' => ['setListTerm', [TRUE]],
      'user patterns' => ['setPatterns', ['user', "%example%\n"]],
      'views of an entity type without settings' => ['setViews', ['media', []]],
      'field of an entity type without settings' => ['setField', ['media', ' ']],
    ];
  }

  /**
   * Tests the settings of an entity type that is not built in.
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
    $this->assertSame([
      'media' => ['views' => ['media_library', 'media'], 'patterns' => ['[TEST%'], 'field' => 'name'],
      'comment' => ['views' => [], 'patterns' => ['[TEST%'], 'field' => ''],
    ], $this->config('testmode.settings')->get('entity_types'));

    $this->testmode->setViews('media', []);
    $this->testmode->setPatterns('media', '');
    $this->assertSame(['node', 'taxonomy_term', 'user', 'media', 'comment'], $this->testmode->getEntityTypeIds(), 'An entry with a field is kept.');

    $this->testmode->setField('media', '');
    $this->assertSame(['node', 'taxonomy_term', 'user', 'comment'], $this->testmode->getEntityTypeIds(), 'An entry without views, patterns or a field is removed.');
    $this->assertSame(['comment' => ['views' => [], 'patterns' => ['[TEST%'], 'field' => '']], $this->config('testmode.settings')->get('entity_types'));
  }

  /**
   * Tests that the built-in entity types use their own settings keys.
   *
   * @param string $entity_type_id
   *   The entity type ID.
   * @param string $views_getter
   *   The getter of the views of the entity type.
   * @param string $patterns_getter
   *   The getter of the patterns of the entity type.
   * @param string $field
   *   The field that the patterns match.
   */
  #[DataProvider('dataProviderBuiltInEntityTypeSettings')]
  public function testBuiltInEntityTypeSettings(string $entity_type_id, string $views_getter, string $patterns_getter, string $field): void {
    $this->testmode->setViews($entity_type_id, ['built_in_view']);
    $this->testmode->setPatterns($entity_type_id, ['[BUILT-IN%']);

    $this->assertSame(['built_in_view'], $this->testmode->{$views_getter}());
    $this->assertSame(['[BUILT-IN%'], $this->testmode->{$patterns_getter}());
    $this->assertSame(['built_in_view'], $this->testmode->getViews($entity_type_id));
    $this->assertSame(['[BUILT-IN%'], $this->testmode->getPatterns($entity_type_id));
    $this->assertSame($field, $this->testmode->getField($entity_type_id));
    $this->assertSame([], $this->config('testmode.settings')->get('entity_types'));

    $this->expectException(\InvalidArgumentException::class);
    $this->expectExceptionMessage(sprintf('The field of the built-in entity type "%s" cannot be changed.', $entity_type_id));

    $this->testmode->setField($entity_type_id, 'name');
  }

  /**
   * Data provider for testBuiltInEntityTypeSettings().
   *
   * @return array<string, array<int, string>>
   *   Test cases.
   */
  public static function dataProviderBuiltInEntityTypeSettings(): array {
    return [
      'node' => ['node', 'getNodeViews', 'getNodePatterns', 'title'],
      'taxonomy_term' => ['taxonomy_term', 'getTermViews', 'getTermPatterns', 'name'],
      'user' => ['user', 'getUserViews', 'getUserPatterns', 'mail'],
    ];
  }

  /**
   * Tests that the settings of a built-in type under 'entity_types' are unused.
   */
  public function testBuiltInEntryIgnored(): void {
    $this->config('testmode.settings')->set('entity_types', ['node' => ['views' => ['other_view'], 'patterns' => ['[OTHER%'], 'field' => 'body']])->save();

    $this->assertSame(['node', 'taxonomy_term', 'user'], $this->testmode->getEntityTypeIds());
    $this->assertSame(['content'], $this->testmode->getViews('node'));
    $this->assertSame(['[TEST%'], $this->testmode->getPatterns('node'));
    $this->assertSame('title', $this->testmode->getField('node'));
  }

  /**
   * Tests that a stored value of the wrong type reads as empty.
   */
  public function testInvalidEntityTypeValues(): void {
    $this->writeRawEntityTypes(['media' => ['views' => 'media', 'patterns' => NULL, 'field' => ['name']]]);

    $this->assertSame([], $this->testmode->getViews('media'));
    $this->assertSame([], $this->testmode->getPatterns('media'));
    $this->assertSame('', $this->testmode->getField('media'));

    $this->testmode->setPatterns('media', ['[TEST%']);

    $this->assertSame(['media' => ['views' => [], 'patterns' => ['[TEST%'], 'field' => '']], $this->config('testmode.settings')->get('entity_types'));

    $this->writeRawEntityTypes(['media' => 'media']);

    $this->testmode->setField('media', 'name');

    $this->assertSame(['media' => ['views' => [], 'patterns' => [], 'field' => 'name']], $this->config('testmode.settings')->get('entity_types'));

    $this->writeRawEntityTypes('media');

    $this->assertSame(['node', 'taxonomy_term', 'user'], $this->testmode->getEntityTypeIds());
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
   * Tests that the update hook adds the setting of other entity types.
   *
   * @param mixed $stored
   *   The stored 'entity_types' value. NULL removes the key.
   * @param array<string, mixed> $expected
   *   The expected 'entity_types' value after the update.
   */
  #[DataProvider('dataProviderUpdateAddsEntityTypes')]
  public function testUpdateAddsEntityTypes(mixed $stored, array $expected): void {
    $config = $this->config('testmode.settings');
    $stored === NULL ? $config->clear('entity_types') : $config->set('entity_types', $stored);
    $config->save(TRUE);
    $legacy = array_diff_key($config->getRawData(), ['entity_types' => TRUE]);

    $this->container->get('module_handler')->loadInclude('testmode', 'install');
    testmode_update_11001();

    $config = $this->config('testmode.settings');
    $this->assertSame($expected, $config->get('entity_types'));
    $this->assertSame($legacy, array_diff_key($config->getRawData(), ['entity_types' => TRUE]), 'The node, term and user settings are unchanged.');
  }

  /**
   * Data provider for testUpdateAddsEntityTypes().
   *
   * @return array<string, array<int, mixed>>
   *   Test cases.
   */
  public static function dataProviderUpdateAddsEntityTypes(): array {
    $media = ['media' => ['views' => ['media'], 'patterns' => ['[TEST%'], 'field' => '']];

    return [
      'missing setting' => [NULL, []],
      'existing setting' => [$media, $media],
    ];
  }

  /**
   * Tests that the deprecated setTermsList() sets the list term flag.
   */
  #[IgnoreDeprecations]
  public function testSetTermsListDeprecated(): void {
    $this->expectUserDeprecationMessage('Testmode::setTermsList() is deprecated in testmode:2.9.0 and is removed from testmode:3.0.0. Use Testmode::setListTerm() instead.');

    $this->assertSame($this->testmode, $this->testmode->setTermsList(FALSE));
    $this->assertFalse($this->testmode->getListTerm());
  }

  /**
   * Tests that the installed settings hold no empty entries.
   */
  public function testInstalledSettings(): void {
    $this->assertSame(['content'], $this->testmode->getNodeViews());
    $this->assertSame([], $this->testmode->getTermViews());
    $this->assertTrue($this->testmode->getListTerm());
    $this->assertSame(['user_admin_people'], $this->testmode->getUserViews());
    $this->assertSame(['[TEST%'], $this->testmode->getNodePatterns());
    $this->assertSame(['[TEST%'], $this->testmode->getTermPatterns());
    $this->assertSame(['%example%'], $this->testmode->getUserPatterns());
    $this->assertSame(100, $this->testmode->getSearchApiMaxItems());
    $this->assertSame(['node', 'taxonomy_term', 'user'], $this->testmode->getEntityTypeIds());
    $this->assertSame([], $this->config('testmode.settings')->get('entity_types'));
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
    $this->testmode->setNodeViews("0\ncontent");

    $this->assertSame(['0', 'content'], $this->testmode->getNodeViews());
  }

  /**
   * Writes an 'entity_types' value that the config schema does not allow.
   *
   * @param mixed $value
   *   The value.
   */
  protected function writeRawEntityTypes(mixed $value): void {
    $data = $this->config('testmode.settings')->getRawData();
    $data['entity_types'] = $value;

    $this->container->get('config.storage')->write('testmode.settings', $data);
    $this->container->get('config.factory')->reset('testmode.settings');
  }

}
