<?php

declare(strict_types=1);

namespace Drupal\Tests\testmode\Functional;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the settings page and the filter pages.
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
   * Views used by this test.
   *
   * @var string[]
   */
  public static $testViews = ['test_testmode_node', 'test_testmode_searchapi'];

  /**
   * Tests that the settings page shows the general settings and the filters.
   */
  public function testSettingsPage(): void {
    $this->drupalLoginAdmin();

    $this->drupalGet('/admin/config/development/testmode');
    $this->assertSession()->fieldValueEquals('mode', '0');
    $this->assertSession()->fieldValueEquals('search_api_max_items', '100');
    $this->assertSession()->linkExists('Add filter');

    $this->assertSession()->elementTextContains('css', 'table', 'Content (node)');
    $this->assertSession()->elementTextContains('css', 'table', 'Taxonomy term (taxonomy_term)');
    $this->assertSession()->elementTextContains('css', 'table', 'User (user)');
    $this->assertSession()->elementTextContains('css', 'table', 'user_admin_people');
    $this->assertSession()->elementTextContains('css', 'table', 'Terms overview');

    $this->submitForm(['search_api_max_items' => '50'], 'Save configuration');
    $this->assertSession()->fieldValueEquals('search_api_max_items', '50');
    $this->assertSame(50, $this->testmode->getSearchApiMaxItems());
  }

  /**
   * Tests adding, editing and deleting a filter.
   */
  public function testFilterLifecycle(): void {
    $this->drupalLoginAdmin();

    $this->drupalGet('/admin/config/development/testmode');
    $this->clickLink('Add filter');
    $this->assertSession()->linkExists('Test entity (entity_test)');
    $this->assertSession()->linkNotExists('Content (node)', 'An entity type with a filter is not offered.');

    $this->clickLink('Test entity (entity_test)');
    $this->assertSession()->pageTextContains('Add a filter for Test entity');
    $this->assertSession()->fieldExists('fields[name]');
    $this->assertSession()->fieldExists('fields[uuid]');

    $this->submitForm([
      'views_other' => "entity_test_*\nfuture_view",
      'patterns' => "[TEST%\n[QA%",
      'fields[uuid]' => TRUE,
      'fields_other' => 'na*',
    ], 'Save');

    $this->assertSession()->addressEquals('/admin/config/development/testmode');
    $this->assertSession()->pageTextContains('Saved the Test entity filter.');
    $this->assertSession()->pageTextContains('The wildcard entity_test_* matches no view yet.');
    $this->assertSession()->elementTextContains('css', 'table', 'entity_test_*, future_view');
    $this->assertSession()->elementTextContains('css', 'table', 'uuid, na*');

    $filter = $this->testmode->getFilter('entity_test');
    $this->assertNotNull($filter);
    $this->assertSame(['entity_test_*', 'future_view'], $filter->getViews());
    $this->assertSame(['[TEST%', '[QA%'], $filter->getPatterns());
    $this->assertSame(['uuid', 'na*'], $filter->getFields());

    $this->drupalGet('/admin/config/development/testmode/filter/entity_test');
    $this->assertSession()->checkboxChecked('fields[uuid]');
    $this->assertSession()->fieldValueEquals('fields_other', 'na*');
    $this->assertSession()->fieldValueEquals('views_other', "entity_test_*\nfuture_view");

    $this->submitForm(['fields[uuid]' => FALSE, 'fields_other' => ''], 'Save');
    $this->assertSame([], $this->testmode->getFilter('entity_test')?->getFields());

    $this->drupalGet('/admin/config/development/testmode/filter/add/entity_test');
    $this->assertSession()->statusCodeEquals(404);

    $this->drupalGet('/admin/config/development/testmode/filter/entity_test/delete');
    $this->submitForm([], 'Delete');
    $this->assertSession()->addressEquals('/admin/config/development/testmode');
    $this->assertNull($this->testmode->getFilter('entity_test'));
  }

  /**
   * Tests that the views picker lists SQL and Search API views of the type.
   */
  public function testViewsPicker(): void {
    $this->drupalLoginAdmin();

    $this->drupalGet('/admin/config/development/testmode/filter/node');
    $this->assertSession()->checkboxChecked('views[content]');
    $this->assertSession()->checkboxNotChecked('views[test_testmode_node]');
    $this->assertSession()->checkboxNotChecked('views[test_testmode_searchapi]');
    $this->assertSession()->pageTextContains('Test Testmode SearchAPI (test_testmode_searchapi), Search API');
    $this->assertSession()->fieldNotExists('views[user_admin_people]');

    $this->submitForm(['views[test_testmode_searchapi]' => TRUE], 'Save');
    $this->assertSame(['content', 'test_testmode_searchapi'], $this->testmode->getFilter('node')?->getViews());
  }

  /**
   * Tests that a field the patterns cannot match is reported.
   */
  public function testFilterValidation(): void {
    $this->drupalLoginAdmin();

    $this->drupalGet('/admin/config/development/testmode/filter/add/entity_test_no_label');
    $this->submitForm(['views_other' => 'no_label_view', 'patterns' => '[TEST%'], 'Save');

    $this->assertSession()->pageTextContains('The entity type "entity_test_no_label" has no label field, so it needs a field to match.');
    $this->assertNull($this->testmode->getFilter('entity_test_no_label'));

    $this->submitForm(['views_other' => 'no_label_view', 'patterns' => '[TEST%', 'fields[name]' => TRUE], 'Save');

    $this->assertSession()->pageTextContains('Saved the Entity Test without label filter.');
    $this->assertSame(['name'], $this->testmode->getFilter('entity_test_no_label')?->getFields());
  }

  /**
   * Tests that the filter pages need the settings permission.
   */
  public function testAccess(): void {
    $this->drupalLogin($this->drupalCreateUser(['access content']));

    foreach (['', '/filter/add', '/filter/add/entity_test', '/filter/node', '/filter/node/delete'] as $path) {
      $this->drupalGet('/admin/config/development/testmode' . $path);
      $this->assertSession()->statusCodeEquals(403);
    }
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
