<?php

declare(strict_types=1);

namespace Drupal\Tests\testmode\Functional;

use Drush\TestTraits\DrushTestTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the Drush commands against an installed site.
 *
 * @group Testmode
 */
#[Group('Testmode')]
#[RunTestsInSeparateProcesses]
class DrushCommandsTest extends TestmodeFunctionalTestBase {

  use DrushTestTrait;

  /**
   * Tests that the commands turn test mode on and off and report it.
   */
  public function testCommands(): void {
    $this->drupalLoginAdmin();

    $this->drush('testmode:status', [], ['field' => 'mode']);
    $this->assertSame('disabled', $this->getOutput());

    $this->drush('testmode:enable');
    $this->assertStringContainsString('[OK] Test mode enabled.', $this->getErrorOutput());

    $this->drush('testmode:enable');
    $this->assertStringContainsString('[OK] Test mode is already enabled.', $this->getErrorOutput());

    $this->drush('testmode:status', [], ['format' => 'json']);
    $status = $this->getOutputFromJSON();
    $this->assertIsArray($status);
    $this->assertSame('enabled', $status['mode']);
    $this->assertSame(['views' => ['content'], 'patterns' => ['[TEST%'], 'field' => ''], $status['entity_types']['node']);
    $this->assertSame(['views' => ['user_admin_people'], 'patterns' => ['%example%'], 'field' => 'mail'], $status['entity_types']['user']);

    $this->drupalGet('/admin/config/development/testmode');
    $this->assertSession()->pageTextContains('Test mode is enabled');

    $this->drush('testmode:disable');
    $this->assertStringContainsString('[OK] Test mode disabled.', $this->getErrorOutput());

    $this->drush('testmode:disable');
    $this->assertStringContainsString('[OK] Test mode is already disabled.', $this->getErrorOutput());

    $this->drush('testmode:status', [], ['field' => 'mode']);
    $this->assertSame('disabled', $this->getOutput());

    $this->drupalGet('/admin/config/development/testmode');
    $this->assertSession()->pageTextNotContains('Test mode is enabled');
  }

}
