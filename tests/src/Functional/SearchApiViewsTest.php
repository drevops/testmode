<?php

declare(strict_types=1);

namespace Drupal\Tests\testmode\Functional;

use Drupal\Tests\search_api\Functional\ExampleContentTrait;
use Drupal\search_api\Entity\Index;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the Search API views.
 *
 * @group Testmode
 */
#[Group('Testmode')]
#[RunTestsInSeparateProcesses]
class SearchApiViewsTest extends TestmodeFunctionalTestBase {

  use ExampleContentTrait;

  /**
   * Modules to enable.
   *
   * @var string[]
   */
  protected static $modules = ['node', 'views', 'search_api', 'entity_test'];

  /**
   * Views used by this test.
   *
   * @var string[]
   */
  public static $testViews = ['test_testmode_searchapi', 'test_testmode_searchapi_entity_test_mul'];

  /**
   * Tests that a listed search view shows only matching items in test mode.
   */
  public function testSearchViewNoCache(): void {
    $labels = $this->createEntities('node', 20);

    \Drupal::getContainer()
      ->get('search_api.index_task_manager')
      ->addItemsAll(Index::load('test_content_index'));
    $this->indexItems('test_content_index');

    $this->filterByPatterns('node', $this->patterns('node'), ['include' => []]);

    // Logging in bypasses the page cache.
    $account = $this->drupalCreateUser();
    $this->assertNotEmpty($account);
    $this->drupalLogin($account);

    $this->filterByPatterns('node', $this->patterns('node'), ['include' => ['test_testmode_searchapi']]);

    $this->drupalGet('/search');
    $this->submitForm([
      'search_api_fulltext' => 'Article',
    ], 'Apply');

    $this->assertLabels(array_merge($labels['other'], $labels['matching']), []);

    $this->testmode->enableTestMode();

    $this->drupalGet('/search');
    $this->submitForm([
      'search_api_fulltext' => 'Article',
    ], 'Apply');

    $this->assertLabels($labels['matching'], $labels['other']);

    $this->filterByPatterns('node', ['[NONE%'], ['include' => ['test_testmode_searchapi']]);

    $this->drupalGet('/search');
    $this->submitForm([
      'search_api_fulltext' => 'Article',
    ], 'Apply');

    $this->assertLabels([], array_merge($labels['other'], $labels['matching']));
  }

  /**
   * Tests that a search view of another entity type shows matching items.
   */
  public function testSearchViewOtherEntityType(): void {
    $labels = $this->createEntities('entity_test_mul', 20);

    \Drupal::getContainer()
      ->get('search_api.index_task_manager')
      ->addItemsAll(Index::load('test_entity_test_mul_index'));
    $this->indexItems('test_entity_test_mul_index');

    $this->filterByPatterns('entity_test_mul', $this->patterns('entity_test_mul'), ['include' => ['test_testmode_searchapi_entity_test_mul']]);

    // Logging in bypasses the page cache.
    $this->drupalLogin($this->drupalCreateUser(['view test entity']));

    $this->drupalGet('/search-entity-test-mul');
    $this->assertLabels(array_merge($labels['other'], $labels['matching']), []);

    $this->testmode->enableTestMode();

    $this->drupalGet('/search-entity-test-mul');
    $this->assertLabels($labels['matching'], $labels['other']);

    $this->filterByPatterns('entity_test_mul', ['[NONE%'], ['include' => ['test_testmode_searchapi_entity_test_mul']]);

    $this->drupalGet('/search-entity-test-mul');
    $this->assertLabels([], array_merge($labels['other'], $labels['matching']));
  }

}
