<?php

declare(strict_types=1);

namespace Drupal\Tests\testmode\Kernel;

use Drupal\Core\Config\FileStorage;
use Drupal\Core\Database\Query\AlterableInterface;
use Drupal\Core\Entity\ContentEntityInterface;
use Drupal\entity_test\Entity\EntityTest;
use Drupal\entity_test\Entity\EntityTestMul;
use Drupal\node\Entity\Node;
use Drupal\node\Entity\NodeType;
use Drupal\search_api\IndexInterface;
use Drupal\search_api\Plugin\views\query\SearchApiQuery;
use Drupal\taxonomy\Entity\Term;
use Drupal\taxonomy\Entity\Vocabulary;
use Drupal\testmode\Hook\TestmodeViewsHooks;
use Drupal\testmode\Testmode;
use Drupal\user\Entity\User;
use Drupal\views\Entity\View;
use Drupal\views\Plugin\views\query\QueryPluginBase;
use Drupal\views\ResultRow;
use Drupal\views\ViewExecutable;
use Drupal\views\Views;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the filtering that TestmodeViewsHooks adds to views.
 *
 * @group Testmode
 */
#[Group('Testmode')]
#[RunTestsInSeparateProcesses]
class ViewsQueryAlterTest extends TestmodeKernelTestBase {

  /**
   * {@inheritdoc}
   *
   * @var string[]
   */
  protected static $modules = [
    'system',
    'user',
    'field',
    'filter',
    'text',
    'node',
    'taxonomy',
    'views',
    'entity_test',
    'testmode',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $this->installEntitySchema('user');
    $this->installEntitySchema('node');
    $this->installEntitySchema('taxonomy_term');
    $this->installEntitySchema('entity_test');
    $this->installEntitySchema('entity_test_mul');
    $this->installSchema('node', ['node_access']);
    $this->installConfig(['filter', 'node', 'views']);

    NodeType::create(['type' => 'article', 'name' => 'Article'])->save();
    Vocabulary::create(['vid' => 'tags', 'name' => 'Tags'])->save();
  }

  /**
   * Tests that a listed view shows only matching items in test mode.
   *
   * @param string $entity_type
   *   The entity type the view lists.
   * @param string $view_id
   *   The fixture view to execute.
   * @param string[] $patterns
   *   The patterns to configure.
   * @param string[] $matching
   *   Labels that match the patterns.
   * @param string[] $other
   *   Labels that do not match the patterns.
   */
  #[DataProvider('dataProviderViewFiltering')]
  public function testViewFiltering(string $entity_type, string $view_id, array $patterns, array $matching, array $other): void {
    $this->importFixtureView($view_id);

    foreach (array_merge($matching, $other) as $label) {
      $this->createEntity($entity_type, $label);
    }

    $all = array_merge($matching, $other);
    sort($all);
    sort($matching);

    $this->setFilter($entity_type, ['patterns' => $patterns]);

    $this->testmode->enableTestMode();
    $this->assertSame($all, $this->executeView($view_id, $entity_type), 'A view that is not listed is not filtered in test mode.');

    $this->setFilter($entity_type, ['views' => [$view_id]]);

    $this->testmode->disableTestMode();
    $this->assertSame($all, $this->executeView($view_id, $entity_type), 'A listed view is not filtered while test mode is disabled.');

    $this->testmode->enableTestMode();
    $this->assertSame($matching, $this->executeView($view_id, $entity_type), 'A listed view shows only matching items in test mode.');
  }

  /**
   * Data provider for testViewFiltering().
   *
   * @return array<string, array<int, mixed>>
   *   Test cases.
   */
  public static function dataProviderViewFiltering(): array {
    return [
      'node' => [
        'node',
        'test_testmode_node',
        ['[TEST%', '[OTHERTEST%'],
        ['[TEST] Article 1', '[OTHERTEST] Article 2'],
        ['Article 3', 'Article [TEST] 4'],
      ],
      'term' => [
        'taxonomy_term',
        'test_testmode_term',
        ['[TEST%'],
        ['[TEST] Term 1', '[TEST] Term 2'],
        ['Term 3', '[OTHERTEST] Term 4'],
      ],
      'user' => [
        'user',
        'test_testmode_user',
        ['%@example.com'],
        ['qa1@example.com', 'qa2@example.com'],
        ['editor@site.test', 'example.com@site.test'],
      ],
      'other entity type, base table only' => [
        'entity_test',
        'test_testmode_entity_test',
        ['[TEST%'],
        ['[TEST] Entity 1', '[TEST] Entity 2'],
        ['Entity 3', '[OTHERTEST] Entity 4'],
      ],
      'other entity type, data table' => [
        'entity_test_mul',
        'test_testmode_entity_test_mul',
        ['[TEST%', '[OTHERTEST%'],
        ['[TEST] Entity 1', '[OTHERTEST] Entity 2'],
        ['Entity 3', 'Entity [TEST] 4'],
      ],
    ];
  }

  /**
   * Tests that the patterns narrow a view whose filter groups use OR.
   */
  public function testOrFilterGroupsNarrowed(): void {
    $this->importFixtureView('test_testmode_node');

    $view = View::load('test_testmode_node');
    $this->assertInstanceOf(View::class, $view);
    $display = &$view->getDisplay('default');
    $display['display_options']['filters']['status'] = [
      'id' => 'status',
      'table' => 'node_field_data',
      'field' => 'status',
      'entity_type' => 'node',
      'entity_field' => 'status',
      'plugin_id' => 'boolean',
      'value' => '1',
      'group' => 1,
    ];
    $display['display_options']['filter_groups'] = [
      'operator' => 'OR',
      'groups' => [1 => 'AND'],
    ];
    $view->save();

    Node::create(['type' => 'article', 'title' => '[TEST] Published', 'status' => 1])->save();
    Node::create(['type' => 'article', 'title' => '[TEST] Draft', 'status' => 0])->save();
    Node::create(['type' => 'article', 'title' => 'Published', 'status' => 1])->save();

    $this->setFilter('node', ['views' => ['test_testmode_node']]);
    $this->setFilter('node', ['patterns' => ['[TEST%']]);

    $this->assertSame(['Published', '[TEST] Published'], $this->executeView('test_testmode_node', 'node'), 'The view filters apply without test mode.');

    $this->testmode->enableTestMode();

    $this->assertSame(['[TEST] Published'], $this->executeView('test_testmode_node', 'node'), 'The patterns narrow the filtered listing and do not add excluded items.');
  }

  /**
   * Tests that cached view results follow the test mode.
   */
  public function testResultsCacheFollowsTestMode(): void {
    $this->importFixtureView('test_testmode_node');

    $view = View::load('test_testmode_node');
    $this->assertInstanceOf(View::class, $view);
    $display = &$view->getDisplay('default');
    $display['display_options']['cache'] = ['type' => 'tag', 'options' => []];
    $view->save();

    Node::create(['type' => 'article', 'title' => '[TEST] Article'])->save();
    Node::create(['type' => 'article', 'title' => 'Article'])->save();

    $this->setFilter('node', ['views' => ['test_testmode_node']]);
    $this->setFilter('node', ['patterns' => ['[TEST%']]);

    $this->assertSame(['Article', '[TEST] Article'], $this->executeView('test_testmode_node', 'node'), 'The view lists every item before test mode is enabled.');

    $this->testmode->enableTestMode();
    $this->assertSame(['[TEST] Article'], $this->executeView('test_testmode_node', 'node'), 'Results cached without test mode are not served in test mode.');

    $this->testmode->disableTestMode();
    $this->assertSame(['Article', '[TEST] Article'], $this->executeView('test_testmode_node', 'node'), 'Results cached in test mode are not served after it is disabled.');
  }

  /**
   * Tests that an empty pattern list leaves a listed view unfiltered.
   */
  public function testEmptyPatternsLeaveViewUnfiltered(): void {
    $this->importFixtureView('test_testmode_node');

    Node::create(['type' => 'article', 'title' => '[TEST] Article'])->save();
    Node::create(['type' => 'article', 'title' => 'Article'])->save();

    $this->setFilter('node', ['views' => ['test_testmode_node']]);
    $this->setFilter('node', ['patterns' => []]);
    $this->testmode->enableTestMode();

    $this->assertSame(['Article', '[TEST] Article'], $this->executeView('test_testmode_node', 'node'));
  }

  /**
   * Tests that every SQL view carries the Testmode cache tag.
   */
  public function testCacheTagAdded(): void {
    $this->importFixtureView('test_testmode_node');

    $view = Views::getView('test_testmode_node');
    $this->assertInstanceOf(ViewExecutable::class, $view);
    $view->setDisplay('default');
    $view->execute();

    $this->assertContains(Testmode::CACHE_VIEWS, $view->element['#cache']['tags'] ?? []);
  }

  /**
   * Tests that a tagged query that is not a select is left as it is.
   */
  public function testFilterTagOnOtherQueryIgnored(): void {
    $query = $this->createMock(AlterableInterface::class);
    $query->expects($this->never())->method('hasTag');

    $this->service(TestmodeViewsHooks::class)->queryTestmodeFilterAlter($query);
  }

  /**
   * Tests that a query from another query plugin is left as it is.
   */
  public function testOtherQueryPluginIgnored(): void {
    $this->setFilter('node', ['views' => ['other_view']]);
    $this->testmode->enableTestMode();

    $view = $this->createMock(ViewExecutable::class);
    $view->method('id')->willReturn('other_view');
    $view->element = [];

    $query = $this->createMock(QueryPluginBase::class);

    $this->service(TestmodeViewsHooks::class)->viewsQueryAlter($view, $query);

    $this->assertArrayNotHasKey('#cache', $view->element);
  }

  /**
   * Tests that a listed view stays unfiltered without the entity table.
   */
  public function testViewWithoutEntityTableUnfiltered(): void {
    $this->importFixtureView('test_testmode_user');

    foreach (['qa@example.com', 'editor@site.test'] as $mail) {
      $this->createEntity('user', $mail);
    }

    $this->setFilter('node', ['views' => ['test_testmode_user']]);
    $this->setFilter('node', ['patterns' => ['[TEST%']]);
    $this->testmode->enableTestMode();

    $this->assertSame(['editor@site.test', 'qa@example.com'], $this->executeView('test_testmode_user', 'user'));
  }

  /**
   * Tests the condition added to a Search API query.
   *
   * @param string $entity_type
   *   The entity type of the view list.
   * @param string[] $labels
   *   Labels of the entities to create.
   * @param string[] $patterns
   *   The patterns to configure.
   * @param bool $valid_datasource
   *   Whether the index holds the datasource of the entity type.
   * @param string[]|null $expected
   *   The expected item IDs of the condition. An empty array expects the
   *   query to be aborted, NULL expects no change.
   * @param int $limit
   *   The Search API item limit.
   */
  #[DataProvider('dataProviderSearchApiQuery')]
  public function testSearchApiQuery(string $entity_type, array $labels, array $patterns, bool $valid_datasource, ?array $expected, int $limit = 100): void {
    foreach ($labels as $label) {
      $this->createEntity($entity_type, $label);
    }

    $this->setFilter($entity_type, ['views' => ['search_view']]);
    $this->setFilter($entity_type, ['patterns' => $patterns]);
    $this->testmode->setSearchApiMaxItems($limit);
    $this->testmode->enableTestMode();

    $index = $this->createMock(IndexInterface::class);
    $index->method('isValidDatasource')->with('entity:' . $entity_type)->willReturn($valid_datasource);

    $query = $this->createMock(SearchApiQuery::class);
    $query->method('getIndex')->willReturn($index);

    if ($expected === NULL) {
      $query->expects($this->never())->method('addCondition');
      $query->expects($this->never())->method('abort');
    }
    elseif ($expected === []) {
      $query->expects($this->never())->method('addCondition');
      $query->expects($this->once())->method('abort');
    }
    else {
      $query->expects($this->once())->method('addCondition')->with('search_api_id', $expected, 'IN', 0);
      $query->expects($this->never())->method('abort');
    }

    $view = $this->createMock(ViewExecutable::class);
    $view->method('id')->willReturn('search_view');
    $view->element = [];

    $this->service(TestmodeViewsHooks::class)->viewsQueryAlter($view, $query);

    $this->assertContains(Testmode::CACHE_VIEWS, $view->element['#cache']['tags']);
  }

  /**
   * Data provider for testSearchApiQuery().
   *
   * @return array<string, array<int, mixed>>
   *   Test cases.
   */
  public static function dataProviderSearchApiQuery(): array {
    $titles = ['[TEST] Article 1', 'Article 2', '[OTHERTEST] Article 3'];

    return [
      'matching items' => ['node', $titles, ['[TEST%', '[OTHERTEST%'], TRUE, ['entity:node/3:en', 'entity:node/1:en']],
      'more matching items than the limit' => ['node', $titles, ['[TEST%', '[OTHERTEST%'], TRUE, ['entity:node/3:en'], 1],
      'no matching items' => ['node', $titles, ['[QA%'], TRUE, []],
      'index without the datasource' => ['node', $titles, ['[TEST%'], FALSE, NULL],
      'no patterns' => ['node', $titles, [], TRUE, NULL],
      'other entity type, matching items' => ['entity_test_mul', $titles, ['[TEST%'], TRUE, ['entity:entity_test_mul/1:en']],
      'other entity type, index without the datasource' => ['entity_test_mul', $titles, ['[TEST%'], FALSE, NULL],
    ];
  }

  /**
   * Imports a fixture view from the testmode_test module.
   *
   * @param string $view_id
   *   The ID of the view to import.
   */
  protected function importFixtureView(string $view_id): void {
    $directory = $this->container->get('extension.list.module')->getPath('testmode') . '/tests/modules/testmode_test/test_views';
    $data = (new FileStorage($directory))->read('views.view.' . $view_id);
    $this->assertIsArray($data);

    $this->container->get('entity_type.manager')->getStorage('view')->create($data)->save();
  }

  /**
   * Creates an entity whose filtered property holds a label.
   *
   * @param string $entity_type
   *   The entity type to create.
   * @param string $label
   *   The node title, term name, user mail or test entity name.
   */
  protected function createEntity(string $entity_type, string $label): void {
    $entity = match ($entity_type) {
      'node' => Node::create(['type' => 'article', 'title' => $label]),
      'taxonomy_term' => Term::create(['vid' => 'tags', 'name' => $label]),
      'user' => User::create(['name' => $this->randomMachineName(), 'mail' => $label, 'status' => 1]),
      'entity_test' => EntityTest::create(['name' => $label]),
      'entity_test_mul' => EntityTestMul::create(['name' => $label]),
      default => throw new \InvalidArgumentException(sprintf('Unsupported entity type "%s".', $entity_type)),
    };

    $entity->save();
  }

  /**
   * Executes a view and returns the sorted labels of its rows.
   *
   * @param string $view_id
   *   The view to execute.
   * @param string $entity_type
   *   The entity type the view lists.
   *
   * @return string[]
   *   The node titles, term names, user mails or test entity names of the
   *   result rows.
   */
  protected function executeView(string $view_id, string $entity_type): array {
    $view = Views::getView($view_id);
    $this->assertInstanceOf(ViewExecutable::class, $view);
    $view->setDisplay('default');
    $view->execute();

    $property = $entity_type === 'user' ? 'mail' : 'label';

    $labels = array_map(static function (ResultRow $row) use ($property): string {
      $entity = $row->_entity;
      if (!$entity instanceof ContentEntityInterface) {
        throw new \UnexpectedValueException('The result row holds no entity.');
      }

      return $property === 'mail' ? (string) $entity->get('mail')->value : (string) $entity->label();
    }, $view->result);

    sort($labels);

    return $labels;
  }

}
