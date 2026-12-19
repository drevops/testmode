<?php

declare(strict_types=1);

namespace Drupal\Tests\testmode\Kernel;

use Drupal\Core\Cache\Cache;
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
   * Tests that getInstance() rejects a service of another class.
   */
  public function testGetInstanceRejectsOtherService(): void {
    \Drupal::getContainer()->set(Testmode::class, new \stdClass());

    $this->expectException(\UnexpectedValueException::class);
    $this->expectExceptionMessage('The service "Drupal\testmode\Testmode" is not an instance of its class.');

    Testmode::getInstance();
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

    $cache = $this->container->get('cache.default');
    $cache->set('testmode_probe', TRUE, Cache::PERMANENT, [Testmode::CACHE_VIEWS]);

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
  }

  /**
   * Tests that a list keeps an entry of '0'.
   */
  public function testZeroEntryKept(): void {
    $this->testmode->setNodeViews("0\ncontent");

    $this->assertSame(['0', 'content'], $this->testmode->getNodeViews());
  }

}
