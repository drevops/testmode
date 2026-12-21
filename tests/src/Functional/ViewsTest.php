<?php

declare(strict_types=1);

namespace Drupal\Tests\testmode\Functional;

use Drupal\views\Views;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the filtering of node, term, user and other entity views.
 *
 * @group Testmode
 */
#[Group('Testmode')]
#[RunTestsInSeparateProcesses]
class ViewsTest extends TestmodeFunctionalTestBase {

  /**
   * {@inheritdoc}
   *
   * @var string[]
   */
  protected static $modules = ['node', 'taxonomy', 'user', 'views', 'dynamic_page_cache', 'entity_test'];

  /**
   * Views used by this test.
   *
   * @var string[]
   */
  public static $testViews = ['test_testmode_node', 'test_testmode_term', 'test_testmode_user', 'test_testmode_entity_test_mul'];

  /**
   * Tests that a listed view shows only matching items in test mode.
   *
   * @param string $type
   *   The type of the listed entities: 'node', 'term', 'user' or
   *   'entity_test_mul'.
   * @param string $view_id
   *   The view to list.
   * @param string $path
   *   The path of the view page.
   * @param string $cache
   *   The cache plugin of the view.
   * @param string[] $headers
   *   The expected 'X-Drupal-Dynamic-Cache' header of 2 consecutive requests.
   */
  #[DataProvider('dataProviderView')]
  public function testView(string $type, string $view_id, string $path, string $cache, array $headers): void {
    $labels = $this->createEntities($type, 20);

    $entity_type_id = $type === 'term' ? 'taxonomy_term' : $type;
    $this->setFilter($entity_type_id, ['views' => [$view_id]]);
    $this->setFilter($entity_type_id, ['patterns' => $this->patterns($type)]);

    $view = Views::getView($view_id);
    $this->assertNotNull($view);
    $view->setDisplay('page_1');
    $view->display_handler->overrideOption('cache', ['type' => $cache]);
    $view->save();

    // Logging in bypasses the page cache. The user lacks 'administer site
    // configuration', so no test mode warning makes the page uncacheable.
    $account = $this->drupalCreateUser(['access content', 'access user profiles', 'access content overview', 'administer users', 'view test entity']);
    $this->drupalLogin($account);

    $this->drupalGet($path);
    $this->assertSession()->responseHeaderContains('X-Drupal-Dynamic-Cache', $headers[0]);
    $this->assertLabels(array_merge($labels['other'], $labels['matching']), []);

    $this->drupalGet($path);
    $this->assertSession()->responseHeaderContains('X-Drupal-Dynamic-Cache', $headers[1]);

    $this->testmode->enableTestMode();

    $this->drupalGet($path);
    $this->assertSession()->responseHeaderContains('X-Drupal-Dynamic-Cache', $headers[0]);
    $this->assertLabels($labels['matching'], $labels['other']);

    $this->drupalGet($path);
    $this->assertSession()->responseHeaderContains('X-Drupal-Dynamic-Cache', $headers[1]);
    $this->assertLabels($labels['matching'], $labels['other']);
  }

  /**
   * Data provider for testView().
   *
   * @return array<string, array<int, mixed>>
   *   Test cases.
   */
  public static function dataProviderView(): array {
    $uncached = ['UNCACHEABLE', 'UNCACHEABLE'];
    $cached = ['MISS', 'HIT'];

    return [
      'node view, no cache' => ['node', 'test_testmode_node', '/test-testmode-node', 'none', $uncached],
      'node view, tag cache' => ['node', 'test_testmode_node', '/test-testmode-node', 'tag', $cached],
      'term view, no cache' => ['term', 'test_testmode_term', '/test-testmode-term', 'none', $uncached],
      'term view, tag cache' => ['term', 'test_testmode_term', '/test-testmode-term', 'tag', $cached],
      'user view, no cache' => ['user', 'test_testmode_user', '/test-testmode-user', 'none', $uncached],
      'user view, tag cache' => ['user', 'test_testmode_user', '/test-testmode-user', 'tag', $cached],
      'content admin view, no cache' => ['node', 'content', '/admin/content', 'none', $uncached],
      'people admin view, no cache' => ['user', 'user_admin_people', '/admin/people', 'none', $uncached],
      'other entity type view, no cache' => ['entity_test_mul', 'test_testmode_entity_test_mul', '/test-testmode-entity-test-mul', 'none', $uncached],
      'other entity type view, tag cache' => ['entity_test_mul', 'test_testmode_entity_test_mul', '/test-testmode-entity-test-mul', 'tag', $cached],
    ];
  }

}
