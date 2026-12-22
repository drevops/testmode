<?php

declare(strict_types=1);

namespace Drupal\Tests\testmode\Functional;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the test mode.
 *
 * @group Testmode
 */
#[Group('Testmode')]
#[RunTestsInSeparateProcesses]
class ModeTest extends TestmodeFunctionalTestBase {

  /**
   * Test that enabling and disabling of test mode works.
   */
  public function testMode(): void {
    $this->assertFalse($this->testmode->isTestMode(), 'Test mode is disabled by default');

    $this->testmode->enableTestMode();

    $this->assertTrue($this->testmode->isTestMode());

    $this->testmode->disableTestMode();

    $this->assertFalse($this->testmode->isTestMode(), 'Test mode is disabled');
  }

  /**
   * Test that enabling test mode shows message for Admin.
   */
  public function testModeAdminMessage(): void {
    $this->drupalLoginAdmin();

    $this->drupalGet('/admin/config/development/testmode');
    $this->assertFalse($this->testmode->isTestMode(), 'Test mode is disabled by default');
    $this->assertSession()->pageTextNotContains('Test mode is enabled. Most likely');

    $this->testmode->enableTestMode();

    $this->assertTrue($this->testmode->isTestMode());
    $this->drupalGet('/admin/config/development/testmode');
    $this->assertSession()->pageTextContains('Test mode is enabled. Most likely');

    $this->testmode->disableTestMode();

    $this->drupalGet('/admin/config/development/testmode');
    $this->assertFalse($this->testmode->isTestMode(), 'Test mode is disabled');
    $this->assertSession()->pageTextNotContains('Test mode is enabled. Most likely');
  }

}
