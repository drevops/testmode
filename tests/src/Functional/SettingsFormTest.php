<?php

declare(strict_types=1);

namespace Drupal\Tests\testmode\Functional;

use Drupal\entity_test\Entity\EntityTest;
use Drupal\testmode\Entity\TestmodeFilter;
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
  protected static $modules = ['testmode', 'entity_test', 'block'];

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
    $this->drupalPlaceBlock('local_actions_block');
    $this->drupalLoginAdmin();

    $this->drupalGet('/admin/config/development/testmode');
    $this->assertSession()->fieldValueEquals('mode', '0');
    $this->assertSession()->fieldValueEquals('search_api_max_items', '100');
    $this->assertSession()->linkExists('Add filter');
    $this->assertSession()->pageTextNotContains('The drift check found problems');

    $table = $this->assertSession()->elementExists('css', 'table');
    $this->assertStringContainsString('Test content', $table->getText());
    $this->assertStringContainsString('Title matches [TEST%', $table->getText());
    $this->assertStringContainsString('The terms overview page', $table->getText());
    $this->assertStringContainsString('Email matches %example%', $table->getText());

    $this->submitForm(['search_api_max_items' => '50'], 'Save configuration');
    $this->assertSession()->fieldValueEquals('search_api_max_items', '50');
    $this->assertSame(50, $this->testmode->getSearchApiMaxItems());
  }

  /**
   * Tests adding, editing, duplicating and deleting a filter.
   */
  public function testFilterLifecycle(): void {
    EntityTest::create(['name' => '[QA] One'])->save();
    EntityTest::create(['name' => 'Two'])->save();

    $this->drupalPlaceBlock('local_actions_block');
    $this->drupalLoginAdmin();

    $this->drupalGet('/admin/config/development/testmode');
    $this->clickLink('Add filter');
    $this->assertSession()->pageTextContains('Choose an entity type to list its views and fields.');

    $this->submitForm(['label' => 'QA entities', 'id' => 'qa_entities', 'entity_type' => 'entity_test'], 'Update form');
    $this->assertSession()->fieldValueEquals('label', 'QA entities');
    $this->assertSession()->fieldValueEquals('conditions[0][field]', 'name');
    $this->assertSession()->optionExists('conditions[0][field]', 'user_id.entity.name');

    $this->submitForm(['conditions[0][values]' => '[QA%'], 'Preview matches');
    $this->assertSession()->pageTextContains('Matches 1 of 2 Test entity items.');
    $this->assertSession()->pageTextContains('[QA] One');

    $this->submitForm(['views_other' => "entity_test_*\nfuture_view"], 'Add condition');
    $this->assertSession()->fieldValueEquals('conditions[0][values]', '[QA%');
    $this->assertSession()->fieldValueEquals('conditions[1][field]', '');

    $this->submitForm([
      'conditions[1][field]' => 'user_id.entity.name',
      'conditions[1][operator]' => 'NOT LIKE',
      'conditions[1][values]' => '%admin%',
    ], 'Save');

    $this->assertSession()->addressEquals('/admin/config/development/testmode');
    $this->assertSession()->pageTextContains('Saved the QA entities filter.');
    $this->assertSession()->pageTextContains("User ID → Name doesn't match %admin%");

    $filter = TestmodeFilter::load('qa_entities');
    $this->assertNotNull($filter);
    $this->assertSame('entity_test', $filter->getTargetEntityTypeId());
    $this->assertSame(['entity_test_*', 'future_view'], $filter->getInclude());
    $this->assertSame([
      ['field' => 'name', 'operator' => 'LIKE', 'values' => ['[QA%']],
      ['field' => 'user_id.entity.name', 'operator' => 'NOT LIKE', 'values' => ['%admin%']],
    ], $filter->getConditions());

    $this->drupalGet('/admin/config/development/testmode/filter/qa_entities');
    $this->assertSession()->fieldDisabled('id');
    $this->assertSession()->pageTextContains('Test entity (entity_test)');
    $this->getSession()->getPage()->pressButton('testmode_remove_0');
    $this->assertSession()->fieldValueEquals('conditions[0][field]', 'user_id.entity.name');
    $this->submitForm([], 'Save');
    $filter = TestmodeFilter::load('qa_entities');
    $this->assertNotNull($filter);
    $this->assertCount(1, $filter->getConditions());

    $this->drupalGet('/admin/config/development/testmode/filter/qa_entities/duplicate');
    $this->assertSession()->fieldValueEquals('label', 'QA entities (copy)');
    $this->submitForm(['id' => 'qa_entities_copy'], 'Save');
    $copy = TestmodeFilter::load('qa_entities_copy');
    $this->assertNotNull($copy);
    $this->assertSame($filter->getConditions(), $copy->getConditions());

    $this->drupalGet('/admin/config/development/testmode/filter/qa_entities/delete');
    $this->submitForm([], 'Delete');
    $this->assertSession()->addressEquals('/admin/config/development/testmode');
    $this->assertNull(TestmodeFilter::load('qa_entities'));
  }

  /**
   * Tests that a bundle condition with "is" offers the bundles as checkboxes.
   */
  public function testBundleCheckboxes(): void {
    $this->drupalLoginAdmin();

    $this->drupalGet('/admin/config/development/testmode/filter/node_title');
    $this->submitForm(['conditions[0][field]' => 'type', 'conditions[0][operator]' => '='], 'Update form');
    $this->assertSession()->fieldExists('conditions[0][values][v:article]');

    $this->submitForm(['conditions[0][values][v:article]' => TRUE], 'Save');
    $this->assertSame([['field' => 'type', 'operator' => '=', 'values' => ['article']]], TestmodeFilter::load('node_title')?->getConditions());
  }

  /**
   * Tests that the views picker lists SQL and Search API views of the type.
   */
  public function testViewsPicker(): void {
    $this->drupalLoginAdmin();

    $this->drupalGet('/admin/config/development/testmode/filter/node_title');
    $this->assertSession()->checkboxChecked('views[content]');
    $this->assertSession()->checkboxNotChecked('views[test_testmode_node]');
    $this->assertSession()->checkboxNotChecked('views[test_testmode_searchapi]');
    $this->assertSession()->pageTextContains('Test Testmode SearchAPI (test_testmode_searchapi), Search API');
    $this->assertSession()->fieldNotExists('views[user_admin_people]');

    $this->submitForm(['views[test_testmode_searchapi]' => TRUE, 'exclude' => 'frontpage'], 'Save');
    $filter = TestmodeFilter::load('node_title');
    $this->assertNotNull($filter);
    $this->assertSame(['content', 'test_testmode_searchapi'], $filter->getInclude());
    $this->assertSame(['frontpage'], $filter->getExclude());
  }

  /**
   * Tests the validation of the filter form.
   */
  public function testFilterValidation(): void {
    $this->drupalLoginAdmin();

    $this->drupalGet('/admin/config/development/testmode/filter/add');
    $this->submitForm(['entity_type' => 'node'], 'Update form');
    $this->submitForm(['conditions[0][values]' => ''], 'Save');

    $this->assertSession()->pageTextContains('Name field is required.');
    $this->assertSession()->pageTextContains('Enter at least 1 value.');
    $this->assertCount(3, TestmodeFilter::loadMultiple(), 'No filter was saved.');
  }

  /**
   * Tests that filters with problems are reported.
   */
  public function testDrift(): void {
    $this->saveFilter('drifted', 'node', [['field_code', 'LIKE', ['QA-%']]], ['label' => 'Drifted']);
    $this->drupalLoginAdmin();

    $this->drupalGet('/admin/config/development/testmode');
    $this->assertSession()->pageTextContains('The drift check found problems in 1 filter: Drifted.');
    $this->assertSession()->pageTextContains('Condition 1: Content has no field "field_code".');
    $this->assertSession()->pageTextContains('Matches no items until you fix it.');

    $this->drupalGet('/admin/reports/status');
    $this->assertSession()->pageTextContains('Testmode filters');
    $this->assertSession()->pageTextContains('1 filter has problems');
  }

  /**
   * Tests that the filter pages need the settings permission.
   */
  public function testAccess(): void {
    $this->drupalLogin($this->drupalCreateUser(['access content']));

    foreach (['', '/filter/add', '/filter/node_title', '/filter/node_title/duplicate', '/filter/node_title/delete'] as $path) {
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
    $this->assertSession()->pageTextNotContains('Test mode is enabled. Most likely');
    $this->drupalGet('/admin/config/development/testmode');

    $this->submitForm([
      'mode' => '1',
    ], 'Save configuration');
    $this->assertTrue($this->testmode->isTestMode());
    $this->assertSession()->pageTextContains('Test mode is enabled. Most likely');
    $this->drupalGet('/admin/config/development/testmode');

    $this->submitForm([
      'mode' => '0',
    ], 'Save configuration');
    $this->assertFalse($this->testmode->isTestMode(), 'Test mode is disabled');
    $this->assertSession()->pageTextNotContains('Test mode is enabled. Most likely');
  }

}
