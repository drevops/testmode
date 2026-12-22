<?php

declare(strict_types=1);

namespace Drupal\Tests\testmode\Kernel;

use Drupal\Core\Logger\RfcLogLevel;
use Drupal\entity_test\Entity\EntityTest;
use Drupal\entity_test\Entity\EntityTestMul;
use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\language\Entity\ConfigurableLanguage;
use Drupal\testmode\Entity\TestmodeFilter;
use Drupal\testmode\FieldPathResolver;
use Drupal\testmode\FilterQuery;
use Drupal\user\Entity\User;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Psr\Log\LoggerInterface;

/**
 * Tests the FilterQuery service.
 *
 * @group Testmode
 */
#[Group('Testmode')]
#[RunTestsInSeparateProcesses]
class FilterQueryTest extends TestmodeKernelTestBase {

  /**
   * {@inheritdoc}
   *
   * @var string[]
   */
  protected static $modules = [
    'system',
    'user',
    'field',
    'language',
    'datetime',
    'entity_test',
    'testmode',
  ];

  /**
   * The filter query service.
   */
  protected FilterQuery $filterQuery;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $this->installEntitySchema('user');
    $this->installEntitySchema('entity_test');
    $this->installEntitySchema('entity_test_mul');
    $this->installConfig(['language']);

    ConfigurableLanguage::createFromLangcode('fr')->save();

    FieldStorageConfig::create(['field_name' => 'field_text', 'entity_type' => 'entity_test', 'type' => 'string', 'cardinality' => -1])->save();
    FieldConfig::create(['field_name' => 'field_text', 'entity_type' => 'entity_test', 'bundle' => 'entity_test'])->save();
    FieldStorageConfig::create(['field_name' => 'field_day', 'entity_type' => 'entity_test', 'type' => 'datetime', 'settings' => ['datetime_type' => 'date']])->save();
    FieldConfig::create(['field_name' => 'field_day', 'entity_type' => 'entity_test', 'bundle' => 'entity_test'])->save();
    FieldStorageConfig::create(['field_name' => 'field_tags', 'entity_type' => 'entity_test_mul', 'type' => 'string', 'cardinality' => -1])->save();
    FieldConfig::create(['field_name' => 'field_tags', 'entity_type' => 'entity_test_mul', 'bundle' => 'entity_test_mul', 'translatable' => TRUE])->save();
    FieldStorageConfig::create(['field_name' => 'field_shared', 'entity_type' => 'entity_test_mul', 'type' => 'string'])->save();
    FieldConfig::create(['field_name' => 'field_shared', 'entity_type' => 'entity_test_mul', 'bundle' => 'entity_test_mul', 'translatable' => FALSE])->save();

    $qa = User::create(['name' => 'qa', 'mail' => 'qa@example.com', 'status' => 1]);
    $qa->save();
    $editor = User::create(['name' => 'editor', 'mail' => 'editor@site.test', 'status' => 1]);
    $editor->save();

    EntityTest::create(['name' => '[TEST] One', 'field_text' => ['QA-1', 'x'], 'user_id' => $qa->id(), 'field_day' => '2009-12-31'])->save();
    EntityTest::create(['name' => 'Two', 'field_text' => ['y'], 'user_id' => $editor->id()])->save();
    EntityTest::create(['user_id' => $qa->id(), 'created' => strtotime('2000-01-01')])->save();
    EntityTest::create(['name' => '[TEST] Four', 'user_id' => $editor->id()])->save();

    $entity = EntityTestMul::create(['name' => '[TEST] English', 'field_tags' => ['alpha'], 'field_shared' => 'qa']);
    $entity->addTranslation('fr', ['name' => 'Français', 'field_tags' => ['beta']]);
    $entity->save();

    $entity = EntityTestMul::create(['name' => 'English', 'field_tags' => ['beta']]);
    $entity->addTranslation('fr', ['name' => '[TEST] Français', 'field_tags' => ['alpha']]);
    $entity->save();

    $this->filterQuery = $this->service(FilterQuery::class);
  }

  /**
   * Tests which rows the filters keep.
   *
   * @param string $entity_type_id
   *   The entity type ID.
   * @param array<int, array<int, array{0: string, 1: string, 2: string[]}>> $filters
   *   The conditions of each filter, as [field, operator, values] tuples.
   * @param string[] $expected
   *   The expected rows as '<id>' or '<id>:<langcode>' for a data table.
   */
  #[DataProvider('dataProviderCondition')]
  public function testCondition(string $entity_type_id, array $filters, array $expected): void {
    $this->assertSame($expected, $this->matchingRows($entity_type_id, $this->filters($entity_type_id, $filters)));
  }

  /**
   * Data provider for testCondition().
   *
   * @return array<string, array<int, mixed>>
   *   Test cases.
   */
  public static function dataProviderCondition(): array {
    return [
      'LIKE on the main table' => ['entity_test', [[['name', 'LIKE', ['[TEST%']]]], ['1', '4']],
      'LIKE with any of the values' => ['entity_test', [[['name', 'LIKE', ['[TEST] O%', 'Tw%']]]], ['1', '2']],
      'NOT LIKE keeps empty values' => ['entity_test', [[['name', 'NOT LIKE', ['[TEST%']]]], ['2', '3']],
      'equals' => ['entity_test', [[['name', '=', ['Two']]]], ['2']],
      'not equals keeps empty values' => ['entity_test', [[['name', '!=', ['Two']]]], ['1', '3', '4']],
      'multi-value field' => ['entity_test', [[['field_text', 'LIKE', ['QA-%']]]], ['1']],
      'multi-value field, any value' => ['entity_test', [[['field_text', '=', ['x', 'y']]]], ['1', '2']],
      'negative on a multi-value field keeps empty fields' => ['entity_test', [[['field_text', 'NOT LIKE', ['QA-%']]]], ['2', '3', '4']],
      'reference' => ['entity_test', [[['user_id.entity.mail', 'LIKE', ['%@example.com']]]], ['1', '3']],
      'negative reference' => ['entity_test', [[['user_id.entity.mail', '!=', ['qa@example.com']]]], ['2', '4']],
      'conditions AND' => ['entity_test', [[['name', 'LIKE', ['[TEST%']], ['user_id.entity.mail', 'LIKE', ['%@example.com']]]], ['1']],
      'filters OR' => ['entity_test', [[['name', '=', ['Two']]], [['field_text', 'LIKE', ['QA-%']]]], ['1', '2']],
      'contains' => ['entity_test', [[['name', 'CONTAINS', ['TEST']]]], ['1', '4']],
      'contains matches % literally' => ['entity_test', [[['name', 'CONTAINS', ['%']]]], []],
      "doesn't contain keeps empty values" => ['entity_test', [[['name', 'NOT CONTAINS', ['TEST']]]], ['2', '3']],
      'starts with' => ['entity_test', [[['name', 'STARTS_WITH', ['[TEST]']]]], ['1', '4']],
      'ends with' => ['entity_test', [[['name', 'ENDS_WITH', ['Four']]]], ['4']],
      'is empty on the main table' => ['entity_test', [[['name', 'EMPTY', []]]], ['3']],
      'is empty on a dedicated table' => ['entity_test', [[['field_text', 'EMPTY', []]]], ['3', '4']],
      'is not empty on a dedicated table' => ['entity_test', [[['field_text', 'NOT EMPTY', []]]], ['1', '2']],
      'greater than' => ['entity_test', [[['id', '>', ['2']]]], ['3', '4']],
      'at most' => ['entity_test', [[['id', '<=', ['1']]]], ['1']],
      'between includes both ends' => ['entity_test', [[['id', 'BETWEEN', ['2', '3']]]], ['2', '3']],
      'newer than a relative time' => ['entity_test', [[['created', 'NEWER', ['-1 hour']]]], ['1', '2', '4']],
      'older than a date' => ['entity_test', [[['created', 'OLDER', ['2010-01-01']]]], ['3']],
      'date-only field in the site time zone' => ['entity_test', [[['field_day', 'OLDER', ['2010-01-01']]]], ['1']],
      'translations on the main table' => ['entity_test_mul', [[['name', 'LIKE', ['[TEST%']]]], ['1:en', '2:fr']],
      'translations of a dedicated field' => ['entity_test_mul', [[['field_tags', '=', ['alpha']]]], ['1:en', '2:fr']],
      'untranslatable field on every translation' => ['entity_test_mul', [[['field_shared', '=', ['qa']]]], ['1:en', '1:fr']],
      'negative on an untranslatable field' => ['entity_test_mul', [[['field_shared', 'NOT LIKE', ['qa']]]], ['2:en', '2:fr']],
    ];
  }

  /**
   * Tests that a filter with errors matches no row and logs a warning.
   */
  public function testFilterWithErrors(): void {
    $logger = $this->createMock(LoggerInterface::class);
    $logger->expects($this->exactly(2))->method('log')->with(RfcLogLevel::WARNING, 'The Testmode filter @label matches no item: @errors', $this->callback(static fn(array $context): bool => $context['@label'] === 'broken' && str_contains($context['@errors'], 'has no field "field_missing"')));
    $this->container->get('logger.factory')->addLogger($logger);

    $broken = [['field_missing', 'LIKE', ['[TEST%']]];

    $this->assertSame(['2'], $this->matchingRows('entity_test', $this->filters('entity_test', [$broken, [['name', '=', ['Two']]]], ['broken', 'valid'])), 'The other filters still apply.');
    $this->assertSame([], $this->matchingRows('entity_test', $this->filters('entity_test', [$broken], ['broken'])), 'A listing with only broken filters is empty.');
  }

  /**
   * Tests adding the filters to a query.
   */
  public function testAlter(): void {
    $filters = $this->filters('entity_test', [[['name', 'LIKE', ['[TEST%']]]]);
    $database = $this->container->get('database');

    $query = $database->select('entity_test', 'base');
    $query->addField('base', 'id');
    $this->assertTrue($this->filterQuery->alter($query, 'entity_test', $filters));
    $this->assertSame(['1', '4'], $query->orderBy('base.id')->execute()?->fetchCol());

    $this->assertFalse($this->filterQuery->alter($database->select('entity_test', 'base'), 'entity_test', []), 'No filters add no condition.');
    $this->assertFalse($this->filterQuery->alter($database->select('users_field_data', 'u'), 'entity_test', $filters), 'A query without the main table gets no condition.');
  }

  /**
   * Tests the Search API item IDs of the matching entities.
   *
   * @param string $entity_type_id
   *   The entity type ID.
   * @param int $limit
   *   The Search API item limit.
   * @param string[] $expected
   *   The expected item IDs.
   */
  #[DataProvider('dataProviderSearchApiItemIds')]
  public function testSearchApiItemIds(string $entity_type_id, int $limit, array $expected): void {
    $this->testmode->setSearchApiMaxItems($limit);

    $this->assertSame($expected, $this->filterQuery->searchApiItemIds($entity_type_id, $this->filters($entity_type_id, [[['name', 'LIKE', ['[TEST%']]]])));
  }

  /**
   * Data provider for testSearchApiItemIds().
   *
   * @return array<string, array<int, mixed>>
   *   Test cases.
   */
  public static function dataProviderSearchApiItemIds(): array {
    return [
      'base table' => ['entity_test', 100, ['entity:entity_test/4:en', 'entity:entity_test/1:en']],
      'translations' => ['entity_test_mul', 100, ['entity:entity_test_mul/2:fr', 'entity:entity_test_mul/1:en']],
      'limit keeps the highest IDs' => ['entity_test_mul', 1, ['entity:entity_test_mul/2:fr']],
    ];
  }

  /**
   * Tests the preview of the entities that a filter matches.
   */
  public function testPreview(): void {
    $filter = $this->filters('entity_test', [[['name', 'LIKE', ['[TEST%']]]])[0];

    $this->assertSame(['count' => 2, 'total' => 4, 'labels' => ['[TEST] Four', '[TEST] One']], $this->filterQuery->preview($filter));
    $this->assertSame(['count' => 2, 'total' => 4, 'labels' => ['[TEST] Four']], $this->filterQuery->preview($filter, 1));

    $entity = EntityTestMul::load(1);
    $this->assertNotNull($entity);
    $entity->getTranslation('fr')->set('name', '[TEST] Français')->save();

    $filter = $this->filters('entity_test_mul', [[['name', 'LIKE', ['[TEST%']]]])[0];
    $preview = $this->filterQuery->preview($filter);
    $this->assertSame([2, 2], [$preview['count'], $preview['total']], 'An entity counts once, whatever number of translations match.');

    $filter = $this->filters('entity_test', [[['name', 'LIKE', []]]])[0];
    $this->expectException(\InvalidArgumentException::class);
    $this->expectExceptionMessage('Condition 1 has no values.');
    $this->filterQuery->preview($filter);
  }

  /**
   * Tests that an entity type that cannot be filtered throws.
   */
  public function testUnfilterableEntityType(): void {
    $this->expectException(\InvalidArgumentException::class);
    $this->expectExceptionMessage('"user_role" is not a content entity type.');

    $this->filterQuery->searchApiItemIds('user_role', []);
  }

  /**
   * Creates unsaved filters.
   *
   * @param string $entity_type_id
   *   The entity type ID.
   * @param array<int, array<int, array{0: string, 1: string, 2: string[]}>> $filters
   *   The conditions of each filter, as [field, operator, values] tuples.
   * @param string[] $labels
   *   The labels of the filters.
   *
   * @return list<\Drupal\testmode\TestmodeFilterInterface>
   *   The filters.
   */
  protected function filters(string $entity_type_id, array $filters, array $labels = []): array {
    $created = [];

    foreach ($filters as $delta => $conditions) {
      $label = $labels[$delta] ?? 'filter_' . $delta;
      $filter = TestmodeFilter::create(['id' => $label, 'label' => $label]);
      $filter->setTargetEntityTypeId($entity_type_id);
      $filter->setConditions(array_map(static fn(array $condition): array => ['field' => $condition[0], 'operator' => $condition[1], 'values' => $condition[2]], $conditions));
      $created[] = $filter;
    }

    return $created;
  }

  /**
   * Gets the rows of the main table that the filters keep.
   *
   * @param string $entity_type_id
   *   The entity type ID.
   * @param \Drupal\testmode\TestmodeFilterInterface[] $filters
   *   The filters.
   *
   * @return string[]
   *   The rows as '<id>', or '<id>:<langcode>' for a data table, sorted.
   */
  protected function matchingRows(string $entity_type_id, array $filters): array {
    $resolver = $this->service(FieldPathResolver::class);
    $table = $resolver->mainTable($entity_type_id);
    $id_column = $resolver->idColumn($entity_type_id);

    $query = $this->container->get('database')->select($table, 'base');
    $query->addField('base', $id_column, 'id');
    $query->addField('base', 'langcode', 'langcode');
    $query->condition($this->filterQuery->condition($query, 'base', $entity_type_id, $filters));

    $rows = [];
    foreach ($query->execute() ?? [] as $row) {
      $rows[] = $table === $entity_type_id ? (string) $row->id : $row->id . ':' . $row->langcode;
    }

    sort($rows);

    return $rows;
  }

}
