<?php

declare(strict_types=1);

namespace Drupal\Tests\testmode\Functional;

use Drupal\testmode\Testmode;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the settings form.
 *
 * @group Testmode
 */
#[Group('Testmode')]
#[RunTestsInSeparateProcesses]
class SettingsFormTest extends TestmodeFunctionalTestBase {

  /**
   * Modules to enable.
   *
   * @var string[]
   */
  protected static $modules = ['testmode', 'entity_test'];

  /**
   * Tests that the form shows the installed settings.
   */
  public function testSettingsFormDefaults(): void {
    $this->drupalLoginAdmin();

    $this->drupalGet('/admin/config/development/testmode');
    $this->assertSession()->fieldValueEquals('mode', '0');
    $this->assertSession()->pageTextContains('Entity types');
    $this->assertSession()->pageTextContains('Content (node)');
    $this->assertSession()->fieldValueEquals('entity_types[node][views]', 'content');
    $this->assertSession()->fieldValueEquals('entity_types[node][patterns]', '[TEST%');
    $this->assertSession()->fieldValueEquals('entity_types[node][field]', '');
    $this->assertSession()->fieldValueEquals('entity_types[taxonomy_term][views]', '');
    $this->assertSession()->fieldValueEquals('entity_types[taxonomy_term][patterns]', '[TEST%');
    $this->assertSession()->fieldValueEquals('list_term', '1');
    $this->assertSession()->fieldValueEquals('entity_types[user][views]', 'user_admin_people');
    $this->assertSession()->fieldValueEquals('entity_types[user][patterns]', '%example%');
    $this->assertSession()->fieldValueEquals('entity_types[user][field]', 'mail');
    $this->assertSession()->fieldValueEquals('entity_types[entity_test][views]', '');
    $this->assertSession()->fieldValueEquals('search_api_max_items', '100');
  }

  /**
   * Tests that a submission saves the settings of every entity type.
   */
  public function testSettingsFormSubmit(): void {
    $this->drupalLoginAdmin();

    $this->drupalGet('/admin/config/development/testmode');

    $this->submitForm([
      'entity_types[node][views]' => Testmode::arrayToMultiline(['vn1', 'vn2']),
      'entity_types[node][patterns]' => Testmode::arrayToMultiline(['pn1', 'pn2']),
      'entity_types[taxonomy_term][views]' => Testmode::arrayToMultiline(['vt1', 'vt2']),
      'entity_types[taxonomy_term][patterns]' => Testmode::arrayToMultiline(['pt1', 'pt2']),
      'list_term' => FALSE,
      'entity_types[user][views]' => Testmode::arrayToMultiline(['vu1', 'vu2']),
      'entity_types[user][patterns]' => Testmode::arrayToMultiline(['pu1', 'pu2']),
      'entity_types[user][field]' => 'name',
      'entity_types[entity_test][views]' => Testmode::arrayToMultiline(['ve1', 've2']),
      'entity_types[entity_test][patterns]' => Testmode::arrayToMultiline(['pe1', 'pe2']),
      'search_api_max_items' => '50',
    ], 'Save configuration');

    $this->assertSession()->pageTextContains('The configuration options have been saved.');

    $expected = [
      'entity_types[node][views]' => ['vn1', 'vn2'],
      'entity_types[node][patterns]' => ['pn1', 'pn2'],
      'entity_types[taxonomy_term][views]' => ['vt1', 'vt2'],
      'entity_types[taxonomy_term][patterns]' => ['pt1', 'pt2'],
      'entity_types[user][views]' => ['vu1', 'vu2'],
      'entity_types[user][patterns]' => ['pu1', 'pu2'],
      'entity_types[entity_test][views]' => ['ve1', 've2'],
      'entity_types[entity_test][patterns]' => ['pe1', 'pe2'],
    ];
    foreach ($expected as $field => $lines) {
      $this->assertSession()->fieldValueEquals($field, Testmode::arrayToMultiline($lines));
    }

    $this->assertSession()->fieldValueEquals('entity_types[user][field]', 'name');
    $this->assertSession()->fieldValueEquals('search_api_max_items', '50');
    $this->assertSession()->checkboxNotChecked('list_term');
    $this->assertSame(['vn1', 'vn2'], $this->testmode->getViews('node'));
    $this->assertSame('name', $this->testmode->getField('user'));
    $this->assertFalse($this->testmode->getListTerm());
  }

  /**
   * Tests that a field the patterns cannot match is reported.
   */
  public function testSettingsFormValidation(): void {
    $this->drupalLoginAdmin();

    $this->drupalGet('/admin/config/development/testmode');

    $this->submitForm([
      'entity_types[entity_test_no_label][views]' => 'no_label_view',
    ], 'Save configuration');

    $this->assertSession()->pageTextContains('The views of Entity Test without label cannot be filtered: The entity type "entity_test_no_label" has no label field, so it needs a field to match.');
    $this->assertSame([], $this->testmode->getViews('entity_test_no_label'));

    $this->submitForm([
      'entity_types[entity_test_no_label][views]' => 'no_label_view',
      'entity_types[entity_test_no_label][field]' => 'name',
    ], 'Save configuration');

    $this->assertSession()->pageTextContains('The configuration options have been saved.');
    $this->assertSession()->fieldValueEquals('entity_types[entity_test_no_label][field]', 'name');
    $this->assertSame(['no_label_view'], $this->testmode->getViews('entity_test_no_label'));
  }

  /**
   * Test that enabling/disabling test mode through the form shows message.
   */
  public function testModeSwitch(): void {
    $this->drupalLoginAdmin();

    $this->drupalGet('/admin/config/development/testmode');
    $this->assertFalse($this->testmode->isTestMode(), 'Test mode is disabled by default');
    $this->assertSession()->pageTextNotContains('Test mode is enabled');
    $this->drupalGet('/admin/config/development/testmode');

    $this->submitForm([
      'mode' => '1',
    ], 'Save configuration');
    $this->assertTrue($this->testmode->isTestMode());
    $this->assertSession()->pageTextContains('Test mode is enabled');
    $this->drupalGet('/admin/config/development/testmode');

    $this->submitForm([
      'mode' => '0',
    ], 'Save configuration');
    $this->assertFalse($this->testmode->isTestMode(), 'Test mode is disabled');
    $this->assertSession()->pageTextNotContains('Test mode is enabled');
  }

}
