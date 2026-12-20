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
   * Test that setting form works correctly.
   */
  public function testSettingsFormDefaults(): void {
    $this->drupalLoginAdmin();

    $this->drupalGet('/admin/config/development/testmode');
    $this->assertSession()->fieldValueEquals('mode', '0');
    $this->assertSession()->fieldValueEquals('views_node', 'content');
    $this->assertSession()->fieldValueEquals('views_term', '');
    $this->assertSession()->fieldValueEquals('list_term', '1');
    $this->assertSession()->fieldValueEquals('views_user', 'user_admin_people');
    $this->assertSession()->fieldValueEquals('pattern_node', '[TEST%');
    $this->assertSession()->fieldValueEquals('pattern_term', '[TEST%');
    $this->assertSession()->fieldValueEquals('pattern_user', '%example%');
    $this->assertSession()->fieldValueEquals('search_api_max_items', '100');
  }

  /**
   * Test that setting form can be submitted correctly.
   */
  public function testSettingsFormSubmit(): void {
    $this->drupalLoginAdmin();

    $this->drupalGet('/admin/config/development/testmode');
    $this->assertSession()->fieldValueEquals('mode', '0');
    $this->assertSession()->fieldValueEquals('views_node', 'content');
    $this->assertSession()->fieldValueEquals('views_term', '');
    $this->assertSession()->fieldValueEquals('list_term', '1');
    $this->assertSession()->fieldValueEquals('views_user', 'user_admin_people');
    $this->assertSession()->fieldValueEquals('pattern_node', '[TEST%');
    $this->assertSession()->fieldValueEquals('pattern_term', '[TEST%');
    $this->assertSession()->fieldValueEquals('pattern_user', '%example%');
    $this->drupalGet('/admin/config/development/testmode');

    $this->submitForm([
      'views_node' => Testmode::arrayToMultiline(['vn1', 'vn2']),
      'views_term' => Testmode::arrayToMultiline(['vt1', 'vt2']),
      'views_user' => Testmode::arrayToMultiline(['vu1', 'vu2']),
      'pattern_node' => Testmode::arrayToMultiline(['pn1', 'pn2']),
      'pattern_term' => Testmode::arrayToMultiline(['pt1', 'pt2']),
      'pattern_user' => Testmode::arrayToMultiline(['pu1', 'pu2']),
      'search_api_max_items' => '50',
    ], 'Save configuration');

    $this->assertSession()->fieldValueEquals('search_api_max_items', '50');

    $this->assertSession()->fieldValueEquals('views_node', Testmode::arrayToMultiline([
      'vn1',
      'vn2',
    ]));
    $this->assertSession()->fieldValueEquals('views_term', Testmode::arrayToMultiline([
      'vt1',
      'vt2',
    ]));
    $this->assertSession()->fieldValueEquals('views_user', Testmode::arrayToMultiline([
      'vu1',
      'vu2',
    ]));
    $this->assertSession()->fieldValueEquals('pattern_node', Testmode::arrayToMultiline([
      'pn1',
      'pn2',
    ]));
    $this->assertSession()->fieldValueEquals('pattern_term', Testmode::arrayToMultiline([
      'pt1',
      'pt2',
    ]));
    $this->assertSession()->fieldValueEquals('pattern_user', Testmode::arrayToMultiline([
      'pu1',
      'pu2',
    ]));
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

  /**
   * Tests the settings of the other entity types.
   */
  public function testEntityTypesSubmit(): void {
    $this->drupalLoginAdmin();

    $this->drupalGet('/admin/config/development/testmode');
    $this->assertSession()->pageTextContains('Other entity types');
    $this->assertSession()->pageTextContains('Test entity (entity_test)');
    $this->assertSession()->fieldValueEquals('entity_types[entity_test][views]', '');
    $this->assertSession()->fieldValueEquals('entity_types[entity_test][patterns]', '');
    $this->assertSession()->fieldValueEquals('entity_types[entity_test][field]', '');
    $this->assertSession()->fieldNotExists('entity_types[user][views]');

    $this->submitForm([
      'entity_types[entity_test_no_label][views]' => 'no_label_view',
    ], 'Save configuration');

    $this->assertSession()->pageTextContains('The views of Entity Test without label cannot be filtered: The entity type "entity_test_no_label" has no label field, so it needs a field to match.');
    $this->assertSame([], $this->testmode->getViews('entity_test_no_label'));

    $this->submitForm([
      'entity_types[entity_test][views]' => Testmode::arrayToMultiline(['ve1', 've2']),
      'entity_types[entity_test][patterns]' => Testmode::arrayToMultiline(['pe1', 'pe2']),
      'entity_types[entity_test_no_label][views]' => 'no_label_view',
      'entity_types[entity_test_no_label][field]' => 'name',
    ], 'Save configuration');

    $this->assertSession()->pageTextContains('The configuration options have been saved.');
    $this->assertSession()->fieldValueEquals('entity_types[entity_test][views]', Testmode::arrayToMultiline(['ve1', 've2']));
    $this->assertSession()->fieldValueEquals('entity_types[entity_test][patterns]', Testmode::arrayToMultiline(['pe1', 'pe2']));
    $this->assertSession()->fieldValueEquals('entity_types[entity_test_no_label][views]', 'no_label_view');
    $this->assertSession()->fieldValueEquals('entity_types[entity_test_no_label][field]', 'name');
    $this->assertSame(['ve1', 've2'], $this->testmode->getViews('entity_test'));
    $this->assertSame('name', $this->testmode->getField('entity_test_no_label'));
  }

}
