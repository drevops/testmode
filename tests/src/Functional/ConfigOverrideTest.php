<?php

declare(strict_types=1);

namespace Drupal\Tests\testmode\Functional;

use Drupal\testmode\ConfigOverride;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests that config overrides apply to the next request after a toggle.
 *
 * @group Testmode
 */
#[Group('Testmode')]
#[RunTestsInSeparateProcesses]
class ConfigOverrideTest extends TestmodeFunctionalTestBase {

  /**
   * {@inheritdoc}
   *
   * @var string[]
   */
  protected static $modules = ['testmode', 'block', 'page_cache'];

  /**
   * {@inheritdoc}
   */
  protected function setUp($import_test_views = FALSE, $modules = []): void {
    parent::setUp($import_test_views, $modules);

    $this->config('system.site')->set('name', 'Stored site name')->save();
    $this->drupalPlaceBlock('system_branding_block', ['id' => 'branding', 'region' => 'header']);

    $this->writeSettings([
      'settings' => [
        ConfigOverride::SETTINGS_KEY => (object) [
          'value' => ['system.site' => ['name' => 'Testmode site name']],
          'required' => TRUE,
        ],
      ],
    ]);
  }

  /**
   * Tests the site name that cached pages show before, in and after test mode.
   */
  public function testToggle(): void {
    $this->drupalGet('/user/login');
    $this->assertSession()->elementTextContains('css', '#block-branding', 'Stored site name');
    $this->drupalGet('/user/login');
    $this->assertSession()->responseHeaderEquals('X-Drupal-Cache', 'HIT');

    $this->testmode->enableTestMode();

    $this->drupalGet('/user/login');
    $this->assertSession()->elementTextContains('css', '#block-branding', 'Testmode site name');

    $this->testmode->disableTestMode();

    $this->drupalGet('/user/login');
    $this->assertSession()->elementTextContains('css', '#block-branding', 'Stored site name');
    $this->assertSame('Stored site name', $this->config('system.site')->get('name'));
  }

  /**
   * Tests that the settings page lists the overrides only in test mode.
   */
  public function testSettingsPage(): void {
    $this->drupalLoginAdmin();

    $this->drupalGet('/admin/config/development/testmode');
    $this->assertSession()->pageTextNotContains('Config overrides');

    $this->testmode->enableTestMode();

    $this->drupalGet('/admin/config/development/testmode');
    $this->assertSession()->pageTextContains('Config overrides');
    $this->assertSession()->elementTextContains('css', '[data-drupal-selector="edit-config-overrides"] table', 'system.site');
    $this->assertSession()->elementTextContains('css', '[data-drupal-selector="edit-config-overrides"] table', '"Testmode site name"');
  }

}
