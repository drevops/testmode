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
  protected static $modules = ['node', 'views', 'search_api'];

  /**
   * Views used by this test.
   *
   * @var string[]
   */
  public static $testViews = ['test_testmode_searchapi'];

  /**
   * Tests that a listed search view shows only matching items in test mode.
   */
  public function testSearchViewNoCache(): void {
    $labels = $this->createEntities('node', 20);

    \Drupal::getContainer()
      ->get('search_api.index_task_manager')
      ->addItemsAll(Index::load('test_content_index'));
    $this->indexItems('test_content_index');

    $this->testmode->setNodePatterns($this->patterns('node'));

    // Logging in bypasses the page cache.
    $account = $this->drupalCreateUser();
    $this->assertNotEmpty($account);
    $this->drupalLogin($account);

    $this->testmode->setNodeViews('test_testmode_searchapi');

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

    $this->testmode->setNodePatterns(['[NONE%']);

    $this->drupalGet('/search');
    $this->submitForm([
      'search_api_fulltext' => 'Article',
    ], 'Apply');

    $this->assertLabels([], array_merge($labels['other'], $labels['matching']));
  }

}
