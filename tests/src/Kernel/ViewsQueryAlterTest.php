<?php

declare(strict_types=1);

namespace Drupal\Tests\testmode\Kernel;

use Drupal\Core\Config\FileStorage;
use Drupal\Core\Database\Query\AlterableInterface;
use Drupal\Core\Entity\ContentEntityInterface;
use Drupal\node\Entity\Node;
use Drupal\node\Entity\NodeType;
use Drupal\search_api\Item\FieldInterface;
use Drupal\search_api\IndexInterface;
use Drupal\search_api\Plugin\views\query\SearchApiQuery;
use Drupal\search_api\Query\ConditionGroup;
use Drupal\search_api\Query\ConditionGroupInterface;
use Drupal\search_api\Query\ConditionInterface;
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
   * @param string $views_setter
   *   The Testmode setter for the list of views of the entity type.
   * @param string $patterns_setter
   *   The Testmode setter for the patterns of the entity type.
   * @param string[] $patterns
   *   The patterns to configure.
   * @param string[] $matching
   *   Labels that match the patterns.
   * @param string[] $other
   *   Labels that do not match the patterns.
   */
  #[DataProvider('dataProviderViewFiltering')]
  public function testViewFiltering(string $entity_type, string $view_id, string $views_setter, string $patterns_setter, array $patterns, array $matching, array $other): void {
    $this->importFixtureView($view_id);

    foreach (array_merge($matching, $other) as $label) {
      $this->createEntity($entity_type, $label);
    }

    $all = array_merge($matching, $other);
    sort($all);
    sort($matching);

    $this->testmode->{$patterns_setter}($patterns);

    $this->testmode->enableTestMode();
    $this->assertSame($all, $this->executeView($view_id, $entity_type), 'A view that is not listed is not filtered in test mode.');

    $this->testmode->{$views_setter}([$view_id]);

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
        'setNodeViews',
        'setNodePatterns',
        ['[TEST%', '[OTHERTEST%'],
        ['[TEST] Article 1', '[OTHERTEST] Article 2'],
        ['Article 3', 'Article [TEST] 4'],
      ],
      'term' => [
        'taxonomy_term',
        'test_testmode_term',
        'setTermViews',
        'setTermPatterns',
        ['[TEST%'],
        ['[TEST] Term 1', '[TEST] Term 2'],
        ['Term 3', '[OTHERTEST] Term 4'],
      ],
      'user' => [
        'user',
        'test_testmode_user',
        'setUserViews',
        'setUserPatterns',
        ['%@example.com'],
        ['qa1@example.com', 'qa2@example.com'],
        ['editor@site.test', 'example.com@site.test'],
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

    $this->testmode->setNodeViews(['test_testmode_node']);
    $this->testmode->setNodePatterns(['[TEST%']);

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

    $this->testmode->setNodeViews(['test_testmode_node']);
    $this->testmode->setNodePatterns(['[TEST%']);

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

    $this->testmode->setNodeViews(['test_testmode_node']);
    $this->testmode->setNodePatterns([]);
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
    $this->testmode->setNodeViews(['other_view']);
    $this->testmode->enableTestMode();

    $view = $this->createMock(ViewExecutable::class);
    $view->method('id')->willReturn('other_view');
    $view->element = [];

    $query = $this->createMock(QueryPluginBase::class);

    $this->service(TestmodeViewsHooks::class)->viewsQueryAlter($view, $query);

    $this->assertArrayNotHasKey('#cache', $view->element);
  }

  /**
   * Tests the conditions added to a Search API query.
   *
   * @param string $view_list
   *   The view list the view is added to: 'node', 'term' or 'user'.
   * @param array<string, array<int, string>> $index_fields
   *   Indexed fields, keyed by field ID, as datasource ID and property path.
   * @param string[] $patterns
   *   The patterns to configure for the view list.
   * @param array<int, array<int, string>> $expected
   *   The expected conditions, as field ID, value and operator.
   */
  #[DataProvider('dataProviderSearchApiQuery')]
  public function testSearchApiQuery(string $view_list, array $index_fields, array $patterns, array $expected): void {
    $setters = [
      'node' => ['setNodeViews', 'setNodePatterns'],
      'term' => ['setTermViews', 'setTermPatterns'],
      'user' => ['setUserViews', 'setUserPatterns'],
    ];
    [$views_setter, $patterns_setter] = $setters[$view_list];

    $this->testmode->{$views_setter}(['search_view']);
    $this->testmode->{$patterns_setter}($patterns);
    $this->testmode->enableTestMode();

    $fields = [];
    foreach ($index_fields as $field_id => [$datasource_id, $property_path]) {
      $field = $this->createMock(FieldInterface::class);
      $field->method('getDatasourceId')->willReturn($datasource_id);
      $field->method('getPropertyPath')->willReturn($property_path);
      $fields[$field_id] = $field;
    }

    $index = $this->createMock(IndexInterface::class);
    $index->method('getFields')->willReturn($fields);

    $added = [];
    $query = $this->createMock(SearchApiQuery::class);
    $query->method('getIndex')->willReturn($index);
    $query->method('createConditionGroup')->willReturnCallback(static fn(string $conjunction): ConditionGroup => new ConditionGroup($conjunction));
    $query->method('addConditionGroup')->willReturnCallback(static function (ConditionGroupInterface $condition_group, int $group = 0) use (&$added, $query): SearchApiQuery {
      $added[] = [$condition_group, $group];

      return $query;
    });
    $query->expects($this->never())->method('addWhere');

    $view = $this->createMock(ViewExecutable::class);
    $view->method('id')->willReturn('search_view');
    $view->element = [];

    $this->service(TestmodeViewsHooks::class)->viewsQueryAlter($view, $query);

    $this->assertContains(Testmode::CACHE_VIEWS, $view->element['#cache']['tags']);

    if ($expected === []) {
      $this->assertSame([], $added);

      return;
    }

    $this->assertCount(1, $added);
    [$condition_group, $group] = $added[0];
    $this->assertSame(0, $group, 'The patterns are added to where group 0.');
    $this->assertSame('OR', $condition_group->getConjunction());

    $conditions = array_map(static function (ConditionInterface|ConditionGroupInterface $condition): array {
      if (!$condition instanceof ConditionInterface) {
        throw new \UnexpectedValueException('The pattern group holds a nested group.');
      }

      return [$condition->getField(), $condition->getValue(), $condition->getOperator()];
    }, $condition_group->getConditions());

    $this->assertSame($expected, $conditions);
  }

  /**
   * Data provider for testSearchApiQuery().
   *
   * @return array<string, array<int, mixed>>
   *   Test cases.
   */
  public static function dataProviderSearchApiQuery(): array {
    return [
      'node title field' => [
        'node',
        [
          'author' => ['entity:node', 'uid:entity:name'],
          'content_title' => ['entity:node', 'title'],
        ],
        ['[TEST%', '[OTHERTEST%'],
        [['content_title', '[TEST%', '='], ['content_title', '[OTHERTEST%', '=']],
      ],
      'term name field' => [
        'term',
        ['term_name' => ['entity:taxonomy_term', 'name']],
        ['[TEST%'],
        [['term_name', '[TEST%', '=']],
      ],
      'user mail field' => [
        'user',
        ['mail' => ['entity:user', 'mail']],
        ['%@example.com'],
        [['mail', '%@example.com', '=']],
      ],
      'property on another datasource' => [
        'node',
        ['title' => ['entity:taxonomy_term', 'title']],
        ['[TEST%'],
        [],
      ],
      'no field for the property' => [
        'node',
        ['body' => ['entity:node', 'body']],
        ['[TEST%'],
        [],
      ],
      'no patterns' => [
        'node',
        ['content_title' => ['entity:node', 'title']],
        [],
        [],
      ],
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
   *   The node title, term name or user mail.
   */
  protected function createEntity(string $entity_type, string $label): void {
    $entity = match ($entity_type) {
      'node' => Node::create(['type' => 'article', 'title' => $label]),
      'taxonomy_term' => Term::create(['vid' => 'tags', 'name' => $label]),
      'user' => User::create(['name' => $this->randomMachineName(), 'mail' => $label, 'status' => 1]),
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
   *   The node titles, term names or user mails of the result rows.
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
