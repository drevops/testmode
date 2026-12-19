<?php

declare(strict_types=1);

namespace Drupal\Tests\testmode\Functional;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the default configuration.
 *
 * @group Testmode
 */
#[Group('Testmode')]
#[RunTestsInSeparateProcesses]
class DefaultConfigTest extends TestmodeFunctionalTestBase {

  /**
   * Test that default configuration is correctly installed.
   */
  public function testDefaultConfig(): void {
    $this->assertSame(['content'], $this->testmode->getNodeViews());
    $this->assertSame([''], $this->testmode->getTermViews());
    $this->assertTrue($this->testmode->getListTerm());
    $this->assertSame(['user_admin_people'], $this->testmode->getUserViews());
    $this->assertSame(['[TEST%'], $this->testmode->getNodePatterns());
    $this->assertSame(['[TEST%'], $this->testmode->getTermPatterns());
    $this->assertSame(['%example%'], $this->testmode->getUserPatterns());
  }

}
