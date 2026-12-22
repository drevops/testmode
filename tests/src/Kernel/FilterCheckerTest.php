<?php

declare(strict_types=1);

namespace Drupal\Tests\testmode\Kernel;

use Drupal\Core\Config\FileStorage;
use Drupal\node\Entity\NodeType;
use Drupal\testmode\Entity\TestmodeFilter;
use Drupal\testmode\FilterChecker;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the FilterChecker service.
 *
 * @group Testmode
 */
#[Group('Testmode')]
#[RunTestsInSeparateProcesses]
class FilterCheckerTest extends TestmodeKernelTestBase {

  /**
   * {@inheritdoc}
   *
   * @var string[]
   */
  protected static $modules = ['system', 'user', 'field', 'filter', 'text', 'node', 'views', 'testmode'];

  /**
   * The checker.
   */
  protected FilterChecker $checker;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $this->installEntitySchema('user');
    $this->installEntitySchema('node');

    NodeType::create(['type' => 'article', 'name' => 'Article'])->save();

    $directory = $this->container->get('extension.list.module')->getPath('testmode') . '/tests/modules/testmode_test/test_views';
    foreach (['test_testmode_node', 'test_testmode_user'] as $view_id) {
      $data = (new FileStorage($directory))->read('views.view.' . $view_id);
      $this->assertIsArray($data);
      $this->container->get('entity_type.manager')->getStorage('view')->create($data)->save();
    }

    $this->checker = $this->service(FilterChecker::class);
  }

  /**
   * Tests the problems of a filter.
   *
   * @param string $entity_type_id
   *   The entity type of the filter.
   * @param array<int, array{0: string, 1: string, 2: string[]}> $conditions
   *   The conditions as [field, operator, values] tuples.
   * @param array<string, mixed> $values
   *   Other values of the filter.
   * @param array<int, array{0: string, 1: string}> $expected
   *   The expected problems as [severity, message] pairs.
   */
  #[DataProvider('dataProviderProblems')]
  public function testProblems(string $entity_type_id, array $conditions, array $values, array $expected): void {
    $filter = $this->saveFilter('test', $entity_type_id, $conditions, $values + ['include' => ['test_testmode_node']]);

    $problems = array_map(static fn(array $problem): array => [$problem['severity'], $problem['message']], $this->checker->problems($filter));

    $this->assertSame($expected, $problems);
    $this->assertSame(array_column(array_filter($expected, static fn(array $problem): bool => $problem[0] === FilterChecker::ERROR), 1), $this->checker->errors($filter), 'Only errors make the filter match nothing.');
  }

  /**
   * Data provider for testProblems().
   *
   * @return array<string, array<int, mixed>>
   *   Test cases.
   */
  public static function dataProviderProblems(): array {
    $title = [['title', 'LIKE', ['[TEST%']]];

    return [
      'no problems' => ['node', $title, [], []],
      'missing entity type' => ['missing', $title, [], [['error', '"missing" is not a content entity type.']]],
      'no conditions' => ['node', [], [], [['error', 'The filter has no conditions.']]],
      'no values' => ['node', [['title', 'LIKE', []]], [], [['error', 'Condition 1 has no values.']]],
      'unknown operator' => ['node', [['title', 'REGEXP', ['x']]], [], [['error', 'Condition 1: the operator "REGEXP" is unknown.']]],
      'operator of another kind of field' => ['node', [['title', 'NEWER', ['-1 hour']]], [], [['error', 'Condition 1: The operator "NEWER" does not apply to Title.']]],
      'more than 1 value' => ['node', [['nid', '>', ['1', '2']]], [], [['error', 'Condition 1: Enter exactly 1 value.']]],
      'between needs 2 values' => ['node', [['nid', 'BETWEEN', ['1']]], [], [['error', 'Condition 1: Enter 2 values: the minimum, then the maximum.']]],
      'not a number' => ['node', [['nid', '>', ['abc']]], [], [['error', 'Condition 1: "abc" is not a whole number.']]],
      'reference that is not an ID' => ['node', [['uid', '!=', ['not-an-id']]], [], [['error', 'Condition 1: "not-an-id" is not a whole number.']]],
      'equal range bounds' => ['node', [['nid', 'BETWEEN', ['5', '5']]], [], []],
      'not a date' => ['node', [['created', 'NEWER', ['someday']]], [], [['error', 'Condition 1: "someday" is not a date or a relative time, such as -1 hour.']]],
      'empty needs no values' => ['node', [['title', 'EMPTY', []]], [], []],
      'missing field' => ['node', [['title', 'LIKE', ['x']], ['field_code', 'LIKE', ['QA-%']]], [], [['error', 'Condition 2: Content has no field "field_code".']]],
      'missing bundle' => ['node', [['type', '=', ['article', 'page']]], [], [['warning', 'Condition 1: Content has no bundle "page".']]],
      'bundle pattern is not checked' => ['node', [['type', 'LIKE', ['pa%']]], [], []],
      'missing view' => ['node', $title, ['include' => ['content', 'media_*'], 'exclude' => ['frontpage']], [['warning', 'The view "content" in the include list does not exist.'], ['warning', 'The view "frontpage" in the exclude list does not exist.']]],
      'view of another entity type' => ['node', $title, ['include' => ['test_testmode_user']], [['warning', 'The view "test_testmode_user" in the include list does not list Content items, so the filter never applies to it.']]],
      'empty include list' => ['node', $title, ['include' => []], [['warning', 'The include list is empty, so the filter applies to no listing.']]],
      'terms overview on another entity type' => ['node', $title, ['terms_overview' => TRUE], [['warning', 'The terms overview option has no effect, because it works only on a Taxonomy term filter.']]],
    ];
  }

  /**
   * Tests that the check covers only enabled filters with problems.
   */
  public function testCheck(): void {
    foreach (TestmodeFilter::loadMultiple() as $filter) {
      $filter->delete();
    }

    $this->saveFilter('valid', 'node', [['title', 'LIKE', ['[TEST%']]], ['include' => ['test_testmode_node']]);
    $this->saveFilter('broken', 'node', [['field_code', 'LIKE', ['QA-%']]], ['include' => ['test_testmode_node']]);
    $this->saveFilter('disabled', 'node', [], ['status' => FALSE]);

    $this->assertSame(['broken'], array_keys($this->checker->check()));

    TestmodeFilter::load('broken')?->delete();
    $this->assertSame([], $this->checker->check());
  }

}
