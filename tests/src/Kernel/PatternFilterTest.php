<?php

declare(strict_types=1);

namespace Drupal\Tests\testmode\Kernel;

use Drupal\Core\Database\Query\ConditionInterface;
use Drupal\Core\Database\Query\SelectInterface;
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
    $this->testmode->setViews('node', ['node_view', 'shared_view']);
    $this->testmode->setViews('taxonomy_term', ['term_view']);
    $this->testmode->setViews('user', ['user_view', 'shared_view']);
    $this->testmode->setViews('entity_test', ['entity_test_view', 'node_view']);
    $this->testmode->setViews('entity_test_mul', ['entity_test_mul_view']);
    $this->testmode->setPatterns('user', $user_patterns);

    foreach (['node', 'taxonomy_term', 'entity_test', 'entity_test_mul'] as $entity_type_id) {
      $this->testmode->setPatterns($entity_type_id, ['%']);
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
      'view in 2 built-in lists' => [TRUE, ['%'], 'shared_view', 'node'],
      'view in a built-in and another list' => [TRUE, ['%'], 'node_view', 'node'],
      'list without patterns' => [TRUE, [], 'user_view', NULL],
      'view in no list' => [TRUE, ['%'], 'other_view', NULL],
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

    $this->testmode->setViews('entity_test_no_label', ['no_label_view']);
    $this->testmode->setPatterns('entity_test_no_label', ['%']);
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
   * @param string|null $field
   *   The field argument.
   * @param string $configured_field
   *   The configured field of a type that is not built in.
   * @param array<string, string|null>|string $expected
   *   The expected target, or the expected exception message.
   */
  #[DataProvider('dataProviderTarget')]
  public function testTarget(string $entity_type_id, ?string $field, string $configured_field, array|string $expected): void {
    if ($configured_field !== '') {
      $this->testmode->setField($entity_type_id, $configured_field);
    }

    if (is_string($expected)) {
      $this->expectException(\InvalidArgumentException::class);
      $this->expectExceptionMessage($expected);
    }

    $this->assertSame($expected, $this->patternFilter->target($entity_type_id, $field));
  }

  /**
   * Data provider for testTarget().
   *
   * @return array<string, array<int, mixed>>
   *   Test cases.
   */
  public static function dataProviderTarget(): array {
    $target = static fn(string $table, string $id, ?string $langcode, string $column, string $entity_type_id): array => [
      'table' => $table,
      'id' => $id,
      'langcode' => $langcode,
      'column' => $column,
      'datasource_id' => 'entity:' . $entity_type_id,
    ];

    return [
      'node' => ['node', NULL, '', $target('node_field_data', 'nid', 'langcode', 'title', 'node')],
      'term' => ['taxonomy_term', NULL, '', $target('taxonomy_term_field_data', 'tid', 'langcode', 'name', 'taxonomy_term')],
      'user' => ['user', NULL, '', $target('users_field_data', 'uid', 'langcode', 'mail', 'user')],
      'base table only' => ['entity_test', NULL, '', $target('entity_test', 'id', 'langcode', 'name', 'entity_test')],
      'data table' => ['entity_test_mul', NULL, '', $target('entity_test_mul_property_data', 'id', 'langcode', 'name', 'entity_test_mul')],
      'configured field' => ['entity_test', NULL, 'uuid', $target('entity_test', 'id', 'langcode', 'uuid', 'entity_test')],
      'field argument' => ['entity_test', 'uuid', '', $target('entity_test', 'id', 'langcode', 'uuid', 'entity_test')],
      'empty field argument over a configured field' => ['entity_test', '', 'uuid', $target('entity_test', 'id', 'langcode', 'name', 'entity_test')],
      'no label, field' => ['entity_test_no_label', 'name', '', $target('entity_test_no_label', 'id', NULL, 'name', 'entity_test_no_label')],
      'missing entity type' => ['missing', NULL, '', '"missing" is not a content entity type.'],
      'config entity type' => ['user_role', NULL, '', '"user_role" is not a content entity type.'],
      'storage without tables' => ['entity_test_no_id', NULL, '', 'The entity type "entity_test_no_id" does not store its entities in SQL tables.'],
      'no label, no field' => ['entity_test_no_label', NULL, '', 'The entity type "entity_test_no_label" has no label field, so it needs a field to match.'],
      'missing field' => ['entity_test', 'missing', '', 'The entity type "entity_test" has no field "missing".'],
      'field in a dedicated table' => ['entity_test', 'field_text', '', 'The field "field_text" of the entity type "entity_test" is not stored in the "entity_test" table.'],
      'field in the base table only' => ['entity_test_mul', 'uuid', '', 'The field "uuid" of the entity type "entity_test_mul" is not stored in the "entity_test_mul_property_data" table.'],
      'integer field' => ['entity_test', 'created', '', 'The field "created" of the entity type "entity_test" does not hold text.'],
      'reference field' => ['entity_test', 'user_id', '', 'The field "user_id" of the entity type "entity_test" does not hold text.'],
    ];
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
    $this->testmode->setPatterns('user', $patterns);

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
   * @param string $field
   *   The field to configure.
   * @param string[] $expected
   *   The expected IDs of the query result.
   */
  #[DataProvider('dataProviderAddConditionOtherEntityType')]
  public function testAddConditionOtherEntityType(string $entity_type_id, string $table, string $field, array $expected): void {
    $this->testmode->setPatterns($entity_type_id, ['[TEST%']);
    $this->testmode->setField($entity_type_id, $field);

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
      'base table only' => ['entity_test', 'entity_test', '', ['1']],
      'data table' => ['entity_test_mul', 'entity_test_mul_property_data', '', ['1', '2']],
      'configured field' => ['entity_test_no_label', 'entity_test_no_label', 'name', ['1']],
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
    $this->testmode->setPatterns($entity_type_id, $patterns);

    if ($entity_type_id === 'entity_test_no_label') {
      $this->testmode->setField($entity_type_id, 'name');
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
    $this->testmode->setPatterns('user', ['%@example.com']);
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

    $this->testmode->setPatterns('missing', ['%']);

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
