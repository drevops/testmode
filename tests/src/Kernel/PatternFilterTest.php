<?php

declare(strict_types=1);

namespace Drupal\Tests\testmode\Kernel;

use Drupal\Core\Database\Query\ConditionInterface;
use Drupal\Core\Database\Query\SelectInterface;
use Drupal\Core\Entity\ContentEntityTypeInterface;
use Drupal\Core\Logger\RfcLogLevel;
use Drupal\entity_test\Entity\EntityTest;
use Drupal\entity_test\Entity\EntityTestMul;
use Drupal\entity_test\Entity\EntityTestNoLabel;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\language\Entity\ConfigurableLanguage;
use Drupal\testmode\PatternFilter;
use Drupal\user\Entity\User;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Psr\Log\LoggerInterface;

/**
 * Tests the PatternFilter service.
 *
 * @group Testmode
 */
#[Group('Testmode')]
#[RunTestsInSeparateProcesses]
class PatternFilterTest extends TestmodeKernelTestBase {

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
    'language',
    'node',
    'taxonomy',
    'entity_test',
    'testmode',
  ];

  /**
   * The pattern filter.
   */
  protected PatternFilter $patternFilter;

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
    $this->installEntitySchema('entity_test_no_label');
    $this->installConfig(['language']);

    ConfigurableLanguage::createFromLangcode('fr')->save();

    FieldStorageConfig::create(['field_name' => 'field_text', 'entity_type' => 'entity_test', 'type' => 'string'])->save();

    foreach (['qa1@example.com', 'editor@site.test', 'QA2@EXAMPLE.COM'] as $mail) {
      User::create(['name' => $mail, 'mail' => $mail, 'status' => 1])->save();
    }

    EntityTest::create(['name' => '[TEST] One'])->save();
    EntityTest::create(['name' => 'Two'])->save();

    $entity = EntityTestMul::create(['name' => '[TEST] English']);
    $entity->addTranslation('fr', ['name' => 'Français']);
    $entity->save();

    $entity = EntityTestMul::create(['name' => 'English']);
    $entity->addTranslation('fr', ['name' => '[TEST] Français']);
    $entity->save();

    EntityTestNoLabel::create(['name' => '[TEST] No label'])->save();
    EntityTestNoLabel::create(['name' => 'No label'])->save();

    $this->patternFilter = $this->service(PatternFilter::class);
  }

  /**
   * Tests which list filters a view.
   *
   * @param bool $mode
   *   Whether test mode is enabled.
   * @param string[] $user_patterns
   *   The user patterns to configure.
   * @param string $view_id
   *   The view to look up.
   * @param string|null $expected
   *   The expected entity type ID.
   */
  #[DataProvider('dataProviderViewType')]
  public function testViewType(bool $mode, array $user_patterns, string $view_id, ?string $expected): void {
    $this->setFilter('node', ['views' => ['node_view', 'shared_view', 'shared_entity_view']]);
    $this->setFilter('taxonomy_term', ['views' => ['term_view']]);
    $this->setFilter('user', ['views' => ['user_view', 'shared_view']]);
    $this->setFilter('entity_test', ['views' => ['entity_test_view', 'shared_entity_view']]);
    $this->setFilter('entity_test_mul', ['views' => ['entity_test_mul_view', 'media_*']]);
    $this->setFilter('user', ['patterns' => $user_patterns]);

    foreach (['node', 'taxonomy_term', 'entity_test', 'entity_test_mul'] as $entity_type_id) {
      $this->setFilter($entity_type_id, ['patterns' => ['%']]);
    }

    $this->testmode->toggleTestMode($mode);

    $this->assertSame($expected, $this->patternFilter->viewType($view_id));
  }

  /**
   * Data provider for testViewType().
   *
   * @return array<string, array<int, mixed>>
   *   Test cases.
   */
  public static function dataProviderViewType(): array {
    return [
      'node view' => [TRUE, ['%'], 'node_view', 'node'],
      'term view' => [TRUE, ['%'], 'term_view', 'taxonomy_term'],
      'user view' => [TRUE, ['%'], 'user_view', 'user'],
      'other entity type view' => [TRUE, ['%'], 'entity_test_view', 'entity_test'],
      'other translatable entity type view' => [TRUE, ['%'], 'entity_test_mul_view', 'entity_test_mul'],
      'view in 2 filters, first by ID' => [TRUE, ['%'], 'shared_view', 'node'],
      'view in 2 filters, other type first by ID' => [TRUE, ['%'], 'shared_entity_view', 'entity_test'],
      'wildcard' => [TRUE, ['%'], 'media_library', 'entity_test_mul'],
      'filter without patterns' => [TRUE, [], 'user_view', NULL],
      'view in no filter' => [TRUE, ['%'], 'other_view', NULL],
      'no test mode' => [FALSE, ['%'], 'entity_test_view', NULL],
    ];
  }

  /**
   * Tests that a view of an entity type that cannot be filtered is logged.
   */
  public function testViewTypeOfUnfilterableEntityType(): void {
    $records = [];
    $logger = $this->createMock(LoggerInterface::class);
    $logger->method('log')->willReturnCallback(static function (mixed $level, string|\Stringable $message, array $context = []) use (&$records): void {
      $records[] = [$level, (string) $message, $context];
    });
    $this->container->get('logger.factory')->addLogger($logger);

    $this->setFilter('entity_test_no_label', ['views' => ['no_label_view']]);
    $this->setFilter('entity_test_no_label', ['patterns' => ['%']]);
    $this->testmode->enableTestMode();

    $this->assertNull($this->patternFilter->viewType('no_label_view'));

    $warnings = array_values(array_filter($records, static fn(array $record): bool => $record[0] === RfcLogLevel::WARNING && ($record[2]['channel'] ?? NULL) === 'testmode'));
    $this->assertCount(1, $warnings);
    $this->assertSame('The view @view is not filtered: @reason', $warnings[0][1]);
    $this->assertSame('no_label_view', $warnings[0][2]['@view']);
    $this->assertSame('The entity type "entity_test_no_label" has no label field, so it needs a field to match.', $warnings[0][2]['@reason']);
  }

  /**
   * Tests the table and columns that the patterns of an entity type match.
   *
   * @param string $entity_type_id
   *   The entity type ID.
   * @param string[]|null $fields
   *   The fields argument.
   * @param string[] $filter_fields
   *   The fields of the filter of the entity type, when not empty.
   * @param array<string, mixed>|string $expected
   *   The expected target, or the expected exception message.
   */
  #[DataProvider('dataProviderTarget')]
  public function testTarget(string $entity_type_id, ?array $fields, array $filter_fields, array|string $expected): void {
    if ($filter_fields !== []) {
      $this->setFilter($entity_type_id, ['fields' => $filter_fields]);
    }

    if (is_string($expected)) {
      $this->expectException(\InvalidArgumentException::class);
      $this->expectExceptionMessage($expected);
    }

    $this->assertSame($expected, $this->patternFilter->target($entity_type_id, $fields));
  }

  /**
   * Data provider for testTarget().
   *
   * @return array<string, array<int, mixed>>
   *   Test cases.
   */
  public static function dataProviderTarget(): array {
    $target = static fn(string $table, string $id, ?string $langcode, array $columns, string $entity_type_id): array => [
      'table' => $table,
      'id' => $id,
      'langcode' => $langcode,
      'columns' => $columns,
      'datasource_id' => 'entity:' . $entity_type_id,
    ];

    return [
      'node' => ['node', NULL, [], $target('node_field_data', 'nid', 'langcode', ['title'], 'node')],
      'term' => ['taxonomy_term', NULL, [], $target('taxonomy_term_field_data', 'tid', 'langcode', ['name'], 'taxonomy_term')],
      'user' => ['user', NULL, [], $target('users_field_data', 'uid', 'langcode', ['mail'], 'user')],
      'base table only' => ['entity_test', NULL, [], $target('entity_test', 'id', 'langcode', ['name'], 'entity_test')],
      'data table' => ['entity_test_mul', NULL, [], $target('entity_test_mul_property_data', 'id', 'langcode', ['name'], 'entity_test_mul')],
      'filter fields' => ['entity_test', NULL, ['uuid'], $target('entity_test', 'id', 'langcode', ['uuid'], 'entity_test')],
      'fields argument' => ['entity_test', ['uuid'], [], $target('entity_test', 'id', 'langcode', ['uuid'], 'entity_test')],
      'empty fields argument over filter fields' => ['entity_test', [], ['uuid'], $target('entity_test', 'id', 'langcode', ['name'], 'entity_test')],
      'several fields' => ['entity_test', ['name', 'uuid'], [], $target('entity_test', 'id', 'langcode', ['name', 'uuid'], 'entity_test')],
      'wildcard' => ['entity_test', ['uu*'], [], $target('entity_test', 'id', 'langcode', ['uuid'], 'entity_test')],
      'wildcard and its own match' => ['entity_test', ['uuid', 'u*'], [], $target('entity_test', 'id', 'langcode', ['uuid'], 'entity_test')],
      'no label, field' => ['entity_test_no_label', ['name'], [], $target('entity_test_no_label', 'id', NULL, ['name'], 'entity_test_no_label')],
      'missing entity type' => ['missing', NULL, [], '"missing" is not a content entity type.'],
      'config entity type' => ['user_role', NULL, [], '"user_role" is not a content entity type.'],
      'storage without tables' => ['entity_test_no_id', NULL, [], 'The entity type "entity_test_no_id" does not store its entities in SQL tables.'],
      'no label, no field' => ['entity_test_no_label', NULL, [], 'The entity type "entity_test_no_label" has no label field, so it needs a field to match.'],
      'missing field' => ['entity_test', ['missing'], [], 'The entity type "entity_test" has no field "missing".'],
      'wildcard without a match' => ['entity_test', ['zz*'], [], 'The wildcard "zz*" matches no field of the entity type "entity_test" that the patterns can match.'],
      'wildcard of unmatchable fields only' => ['entity_test', ['field_*'], [], 'The wildcard "field_*" matches no field of the entity type "entity_test" that the patterns can match.'],
      'field in a dedicated table' => ['entity_test', ['field_text'], [], 'The field "field_text" of the entity type "entity_test" is not stored in the "entity_test" table.'],
      'field in the base table only' => ['entity_test_mul', ['uuid'], [], 'The field "uuid" of the entity type "entity_test_mul" is not stored in the "entity_test_mul_property_data" table.'],
      'integer field' => ['entity_test', ['created'], [], 'The field "created" of the entity type "entity_test" does not hold text.'],
      'reference field' => ['entity_test', ['user_id'], [], 'The field "user_id" of the entity type "entity_test" does not hold text.'],
    ];
  }

  /**
   * Tests the fields that the patterns can match.
   */
  public function testMatchableFields(): void {
    $fields = $this->patternFilter->matchableFields('entity_test');

    $this->assertArrayHasKey('name', $fields);
    $this->assertArrayHasKey('uuid', $fields);
    $this->assertSame('Name', $fields['name']);
    $this->assertArrayNotHasKey('created', $fields, 'Integer fields are left out.');
    $this->assertArrayNotHasKey('user_id', $fields, 'Reference fields are left out.');
    $this->assertArrayNotHasKey('field_text', $fields, 'Fields in dedicated tables are left out.');

    $names = array_keys($fields);
    $sorted = $names;
    sort($sorted);
    $this->assertSame($sorted, $names, 'The fields are sorted by name.');

    $this->assertArrayNotHasKey('uuid', $this->patternFilter->matchableFields('entity_test_mul'), 'Fields outside the data table are left out.');
  }

  /**
   * Tests the entity types that a filter can apply to.
   */
  public function testFilterableEntityTypes(): void {
    $entity_types = $this->patternFilter->filterableEntityTypes();
    $ids = array_keys($entity_types);

    foreach (['node', 'taxonomy_term', 'user', 'entity_test', 'entity_test_mul', 'entity_test_no_label'] as $entity_type_id) {
      $this->assertContains($entity_type_id, $ids);
    }

    $this->assertNotContains('entity_test_no_id', $ids, 'Entity types without SQL tables are left out.');
    $this->assertNotContains('user_role', $ids, 'Config entity types are left out.');

    $labels = array_map(static fn(ContentEntityTypeInterface $entity_type): string => (string) $entity_type->getLabel(), array_values($entity_types));
    $sorted = $labels;
    natcasesort($sorted);
    $this->assertSame(array_values($sorted), $labels, 'The entity types are sorted by label.');
  }

  /**
   * Tests the condition added to a select query.
   *
   * @param string[] $aliases
   *   Aliases under which the 'users_field_data' table is joined to the
   *   'users' base table.
   * @param string[] $patterns
   *   The user patterns to configure.
   * @param string|null $expected_column
   *   The expected column of the condition, NULL when no condition is added.
   * @param string[] $expected_uids
   *   The expected user IDs of the query result.
   */
  #[DataProvider('dataProviderAddCondition')]
  public function testAddCondition(array $aliases, array $patterns, ?string $expected_column, array $expected_uids): void {
    $this->setFilter('user', ['patterns' => $patterns]);

    $query = $this->container->get('database')->select('users', 'base');
    $query->addField('base', 'uid', 'value');
    $query->condition('base.uid', 0, '>');

    foreach ($aliases as $alias) {
      $query->join('users_field_data', $alias, sprintf('[%s].[uid] = [base].[uid]', $alias));
    }

    $this->assertSame($expected_column !== NULL, $this->patternFilter->addCondition($query, 'user'));

    $conditions = $query->conditions();
    if ($expected_column === NULL) {
      $this->assertCount(2, $conditions);

      return;
    }

    $this->assertCount(3, $conditions);
    $group = $conditions[1]['field'];
    $this->assertInstanceOf(ConditionInterface::class, $group);
    $this->assertSame('OR', $group->conditions()['#conjunction']);
    $this->assertSame($expected_column, $group->conditions()[0]['field']);
    $this->assertSame('LIKE', $group->conditions()[0]['operator']);

    $this->assertSame($expected_uids, $this->fetchSorted($query));
  }

  /**
   * Data provider for testAddCondition().
   *
   * @return array<string, array<int, mixed>>
   *   Test cases.
   */
  public static function dataProviderAddCondition(): array {
    return [
      'table under its own name' => [['users_field_data'], ['%@example.com'], 'users_field_data.mail', ['1', '3']],
      'table under another alias' => [['u'], ['%@example.com'], 'u.mail', ['1', '3']],
      'own name preferred' => [['u', 'users_field_data'], ['qa1%'], 'users_field_data.mail', ['1']],
      'first alias' => [['u', 'u2'], ['editor%'], 'u.mail', ['2']],
      'no patterns' => [['users_field_data'], [], NULL, []],
      'table not in the query' => [[], ['%@example.com'], NULL, []],
    ];
  }

  /**
   * Tests the condition added to a query of another entity type.
   *
   * @param string $entity_type_id
   *   The entity type ID.
   * @param string $table
   *   The table to select from.
   * @param string[] $fields
   *   The fields to configure.
   * @param string[] $patterns
   *   The patterns to configure.
   * @param string[] $expected
   *   The expected IDs of the query result.
   */
  #[DataProvider('dataProviderAddConditionOtherEntityType')]
  public function testAddConditionOtherEntityType(string $entity_type_id, string $table, array $fields, array $patterns, array $expected): void {
    $this->setFilter($entity_type_id, ['patterns' => $patterns, 'fields' => $fields]);

    $query = $this->container->get('database')->select($table, 'e');
    $query->addField('e', 'id', 'value');

    $this->assertTrue($this->patternFilter->addCondition($query, $entity_type_id));
    $this->assertSame($expected, $this->fetchSorted($query));
  }

  /**
   * Data provider for testAddConditionOtherEntityType().
   *
   * @return array<string, array<int, mixed>>
   *   Test cases.
   */
  public static function dataProviderAddConditionOtherEntityType(): array {
    return [
      'base table only' => ['entity_test', 'entity_test', [], ['[TEST%'], ['1']],
      'data table' => ['entity_test_mul', 'entity_test_mul_property_data', [], ['[TEST%'], ['1', '2']],
      'configured field' => ['entity_test_no_label', 'entity_test_no_label', ['name'], ['[TEST%'], ['1']],
      'label field without a match' => ['entity_test', 'entity_test', [], ['en'], []],
      'any of several fields matches' => ['entity_test', 'entity_test', ['name', 'langcode'], ['en'], ['1', '2']],
      'any of several patterns matches' => ['entity_test', 'entity_test', ['name'], ['[TEST%', 'Two'], ['1', '2']],
    ];
  }

  /**
   * Tests the Search API item IDs of the matching entities.
   *
   * @param string $entity_type_id
   *   The entity type ID.
   * @param string[] $patterns
   *   The patterns to configure.
   * @param string[] $expected
   *   The expected item IDs.
   */
  #[DataProvider('dataProviderSearchApiItemIds')]
  public function testSearchApiItemIds(string $entity_type_id, array $patterns, array $expected): void {
    $this->setFilter($entity_type_id, ['patterns' => $patterns]);

    if ($entity_type_id === 'entity_test_no_label') {
      $this->setFilter($entity_type_id, ['fields' => 'name']);
    }

    $this->assertSame($expected, $this->patternFilter->searchApiItemIds($entity_type_id));
  }

  /**
   * Data provider for testSearchApiItemIds().
   *
   * @return array<string, array<int, mixed>>
   *   Test cases.
   */
  public static function dataProviderSearchApiItemIds(): array {
    return [
      'matching users' => ['user', ['%@example.com'], ['entity:user/3:en', 'entity:user/1:en']],
      'several patterns' => ['user', ['qa1%', 'editor%'], ['entity:user/2:en', 'entity:user/1:en']],
      'no matching user' => ['user', ['%@qa.test'], []],
      'no patterns' => ['user', [], []],
      'other entity type' => ['entity_test', ['[TEST%'], ['entity:entity_test/1:en']],
      'translations' => ['entity_test_mul', ['[TEST%'], ['entity:entity_test_mul/2:fr', 'entity:entity_test_mul/1:en']],
      'all translations' => ['entity_test_mul', ['%'], ['entity:entity_test_mul/2:en', 'entity:entity_test_mul/2:fr', 'entity:entity_test_mul/1:en', 'entity:entity_test_mul/1:fr']],
      'no langcode field' => ['entity_test_no_label', ['[TEST%'], ['entity:entity_test_no_label/1:und']],
    ];
  }

  /**
   * Tests the Search API item limit.
   *
   * @param int $limit
   *   The Search API item limit. 2 users from setUp() match the pattern.
   * @param string[] $expected
   *   The expected item IDs.
   */
  #[DataProvider('dataProviderSearchApiItemIdsLimit')]
  public function testSearchApiItemIdsLimit(int $limit, array $expected): void {
    $this->setFilter('user', ['patterns' => ['%@example.com']]);
    $this->testmode->setSearchApiMaxItems($limit);

    $this->assertSame($expected, $this->patternFilter->searchApiItemIds('user'));
  }

  /**
   * Data provider for testSearchApiItemIdsLimit().
   *
   * @return array<string, array<int, mixed>>
   *   Test cases.
   */
  public static function dataProviderSearchApiItemIdsLimit(): array {
    return [
      'under the limit' => [3, ['entity:user/3:en', 'entity:user/1:en']],
      'at the limit' => [2, ['entity:user/3:en', 'entity:user/1:en']],
      'over the limit keeps the highest ID' => [1, ['entity:user/3:en']],
    ];
  }

  /**
   * Tests that an entity type that cannot be filtered is rejected.
   *
   * @param string $method
   *   The PatternFilter method that takes the entity type ID.
   * @param array<int, mixed> $arguments
   *   The arguments that precede the entity type ID.
   * @param mixed $expected
   *   The expected result when the entity type has no patterns.
   */
  #[DataProvider('dataProviderUnfilterableEntityType')]
  public function testUnfilterableEntityType(string $method, array $arguments, mixed $expected): void {
    $arguments = array_map(fn(mixed $argument): mixed => $argument === 'query' ? $this->container->get('database')->select('entity_test', 'e') : $argument, $arguments);

    $this->assertSame($expected, $this->patternFilter->{$method}(...[...$arguments, 'missing']), 'An entity type without patterns is not resolved.');

    $this->setFilter('missing', ['patterns' => ['%']]);

    $this->expectException(\InvalidArgumentException::class);
    $this->expectExceptionMessage('"missing" is not a content entity type.');

    $this->patternFilter->{$method}(...[...$arguments, 'missing']);
  }

  /**
   * Data provider for testUnfilterableEntityType().
   *
   * @return array<string, array<int, mixed>>
   *   Test cases.
   */
  public static function dataProviderUnfilterableEntityType(): array {
    return [
      'addCondition' => ['addCondition', ['query'], FALSE],
      'searchApiItemIds' => ['searchApiItemIds', [], []],
    ];
  }

  /**
   * Fetches the sorted values of a query.
   *
   * @param \Drupal\Core\Database\Query\SelectInterface $query
   *   The query, with a 'value' field.
   *
   * @return string[]
   *   The values.
   */
  protected function fetchSorted(SelectInterface $query): array {
    $values = array_map(strval(...), $query->execute()?->fetchCol() ?? []);
    sort($values);

    return $values;
  }

}
