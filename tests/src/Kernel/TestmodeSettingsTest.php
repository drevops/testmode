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
   * @param mixed $value
   *   The value to set.
   * @param bool $mode
   *   Whether test mode is enabled.
   */
  #[DataProvider('dataProviderSetterInvalidatesViews')]
  public function testSetterInvalidatesViews(string $setter, mixed $value, bool $mode): void {
    $this->testmode->toggleTestMode($mode);
    $cache = $this->setViewsCacheProbe();

    $this->testmode->{$setter}($value);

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
      'setNodeViews' => ['view'],
      'setTermViews' => ['view'],
      'setListTerm' => FALSE,
      'setUserViews' => ['view'],
      'setNodePatterns' => ['[QA%'],
      'setTermPatterns' => ['[QA%'],
      'setUserPatterns' => ['%@qa.test'],
      'setSearchApiMaxItems' => 50,
    ];

    $cases = [];
    foreach ($setters as $setter => $value) {
      $cases[$setter . ', test mode'] = [$setter, $value, TRUE];
      $cases[$setter . ', no test mode'] = [$setter, $value, FALSE];
    }

    return $cases;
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
    $this->assertSame(1000, $this->testmode->getSearchApiMaxItems());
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
      'missing' => [NULL, 1000],
      'zero' => [0, 1000],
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
      'missing' => [NULL, 1000],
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

}
