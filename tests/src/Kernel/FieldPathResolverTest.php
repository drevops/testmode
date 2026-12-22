<?php

declare(strict_types=1);

namespace Drupal\Tests\testmode\Kernel;

use Drupal\Core\Entity\ContentEntityTypeInterface;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\node\Entity\NodeType;
use Drupal\testmode\FieldColumn;
use Drupal\testmode\FieldPathResolver;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the FieldPathResolver service.
 *
 * @group Testmode
 */
#[Group('Testmode')]
#[RunTestsInSeparateProcesses]
class FieldPathResolverTest extends TestmodeKernelTestBase {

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
    'options',
    'node',
    'entity_test',
    'testmode',
  ];

  /**
   * The resolver.
   */
  protected FieldPathResolver $resolver;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $this->installEntitySchema('user');
    $this->installEntitySchema('node');
    $this->installEntitySchema('entity_test');
    $this->installEntitySchema('entity_test_mul');

    NodeType::create(['type' => 'article', 'name' => 'Article'])->save();

    FieldStorageConfig::create(['field_name' => 'field_text', 'entity_type' => 'entity_test', 'type' => 'string'])->save();
    FieldStorageConfig::create(['field_name' => 'field_body', 'entity_type' => 'entity_test', 'type' => 'text_with_summary'])->save();
    FieldStorageConfig::create([
      'field_name' => 'field_list',
      'entity_type' => 'entity_test',
      'type' => 'list_string',
      'settings' => ['allowed_values' => ['alpha' => 'Alpha', 'beta' => 'Beta']],
    ])->save();

    $this->resolver = $this->service(FieldPathResolver::class);
  }

  /**
   * Tests resolving a field path to its columns.
   *
   * @param string $entity_type_id
   *   The entity type ID.
   * @param string $path
   *   The field path.
   * @param array<int, array<int, mixed>>|string $expected
   *   The expected columns as [table, column, in main table, dedicated, entity
   *   ID column, langcode column] tuples, or the expected exception message.
   */
  #[DataProvider('dataProviderResolve')]
  public function testResolve(string $entity_type_id, string $path, array|string $expected): void {
    if (is_string($expected)) {
      $this->expectException(\InvalidArgumentException::class);
      $this->expectExceptionMessage($expected);
    }

    $columns = array_map(static fn(FieldColumn $column): array => [$column->table, $column->column, $column->inMainTable, $column->dedicated, $column->entityIdColumn, $column->langcodeColumn], $this->resolver->resolve($entity_type_id, $path));

    $this->assertSame($expected, $columns);
  }

  /**
   * Data provider for testResolve().
   *
   * @return array<string, array<int, mixed>>
   *   Test cases.
   */
  public static function dataProviderResolve(): array {
    return [
      'main table' => ['node', 'title', [['node_field_data', 'title', TRUE, FALSE, 'nid', NULL]]],
      'base table only' => ['node', 'uuid', [['node', 'uuid', FALSE, FALSE, 'nid', NULL]]],
      'main property by name' => ['node', 'title.value', [['node_field_data', 'title', TRUE, FALSE, 'nid', NULL]]],
      'reference' => ['node', 'uid.entity.mail', [['node_field_data', 'uid', TRUE, FALSE, 'nid', NULL], ['users_field_data', 'mail', TRUE, FALSE, 'uid', NULL]]],
      'base table entity type' => ['entity_test', 'name', [['entity_test', 'name', TRUE, FALSE, 'id', NULL]]],
      'dedicated table' => ['entity_test', 'field_text', [['entity_test__field_text', 'field_text_value', FALSE, TRUE, 'entity_id', 'langcode']]],
      'reference from a base table' => ['entity_test', 'user_id.entity.name', [['entity_test', 'user_id', TRUE, FALSE, 'id', NULL], ['users_field_data', 'name', TRUE, FALSE, 'uid', NULL]]],
      'empty path' => ['node', '', 'No field is selected.'],
      'missing field' => ['node', 'field_missing', 'Content has no field "field_missing".'],
      'missing property' => ['node', 'title.nope', 'The field "title" of Content has no property "nope".'],
      'too many parts' => ['node', 'title.value.x', '"title.value.x" is not a valid field path.'],
      'not a reference' => ['node', 'title.entity.name', '"title" is not a reference to content, so the path "title.entity.name" cannot go through it.'],
      'reference to config' => ['node', 'type.entity.name', '"type" is not a reference to content, so the path "type.entity.name" cannot go through it.'],
      'no field after entity' => ['node', 'uid.entity', 'The path "uid.entity" needs a field of User after "entity".'],
      'missing target field' => ['node', 'uid.entity.missing', 'User has no field "missing".'],
      'second reference' => ['node', 'uid.entity.roles.entity.label', 'The path "uid.entity.roles.entity.label" follows more than 1 reference.'],
      'password' => ['user', 'pass', 'The field "pass" of User holds a password, so it cannot be matched.'],
      'password through a reference' => ['node', 'uid.entity.pass', 'The field "pass" of User holds a password, so it cannot be matched.'],
      'config entity type' => ['user_role', 'label', '"user_role" is not a content entity type.'],
      'missing entity type' => ['missing', 'label', '"missing" is not a content entity type.'],
    ];
  }

  /**
   * Tests the field options of an entity type.
   */
  public function testOptions(): void {
    $options = $this->resolver->options('node');

    $this->assertSame(['Content', 'Authored by (uid) → User'], array_keys($options), 'The fields of the entity type come first, then 1 group per content reference.');
    $this->assertSame('Title (title)', $options['Content']['title']);
    $entity_test_options = $this->resolver->options('entity_test');
    $this->assertSame('entity_test.field_body: summary (field_body.summary)', $entity_test_options['Test entity']['field_body.summary'] ?? NULL, 'Other stored properties of a field are listed.');
    $this->assertSame('Email (uid.entity.mail)', $options['Authored by (uid) → User']['uid.entity.mail']);
    $this->assertArrayNotHasKey('uid.entity.pass', $options['Authored by (uid) → User'], 'Password fields are left out.');
  }

  /**
   * Tests the values of a field that form a closed set.
   *
   * @param string $entity_type_id
   *   The entity type ID.
   * @param string $path
   *   The field path.
   * @param array<string, string>|null $expected
   *   The expected choices.
   */
  #[DataProvider('dataProviderChoices')]
  public function testChoices(string $entity_type_id, string $path, ?array $expected): void {
    $choices = $this->resolver->choices($entity_type_id, $path);

    $this->assertSame($expected, $choices === NULL ? NULL : array_map(strval(...), array_combine(array_map(strval(...), array_keys($choices)), $choices)));
  }

  /**
   * Data provider for testChoices().
   *
   * @return array<string, array<int, mixed>>
   *   Test cases.
   */
  public static function dataProviderChoices(): array {
    return [
      'bundle' => ['node', 'type', ['article' => 'Article']],
      'boolean' => ['node', 'promote', ['1' => 'On', '0' => 'Off']],
      'list' => ['entity_test', 'field_list', ['alpha' => 'Alpha', 'beta' => 'Beta']],
      'boolean through a reference' => ['node', 'uid.entity.status', ['1' => 'On', '0' => 'Off']],
      'text' => ['node', 'title', NULL],
      'missing field' => ['node', 'field_missing', NULL],
    ];
  }

  /**
   * Tests the kind of value that a field path holds.
   *
   * @param string $entity_type_id
   *   The entity type ID.
   * @param string $path
   *   The field path.
   * @param string|null $expected
   *   The expected kind.
   */
  #[DataProvider('dataProviderKind')]
  public function testKind(string $entity_type_id, string $path, ?string $expected): void {
    $this->assertSame($expected, $this->resolver->kind($entity_type_id, $path));
  }

  /**
   * Data provider for testKind().
   *
   * @return array<string, array<int, string|null>>
   *   Test cases.
   */
  public static function dataProviderKind(): array {
    return [
      'text' => ['node', 'title', 'text'],
      'number' => ['node', 'nid', 'number'],
      'timestamp' => ['node', 'created', 'timestamp'],
      'bundle' => ['node', 'type', 'bundle'],
      'boolean' => ['node', 'status', 'boolean'],
      'reference' => ['node', 'uid', 'reference'],
      'field of a referenced entity' => ['node', 'uid.entity.mail', 'text'],
      'list' => ['entity_test', 'field_list', 'list'],
      'missing field' => ['node', 'field_missing', NULL],
    ];
  }

  /**
   * Tests the label of a field path.
   *
   * @param string $path
   *   The field path of a node.
   * @param string $expected
   *   The expected label.
   */
  #[DataProvider('dataProviderLabel')]
  public function testLabel(string $path, string $expected): void {
    $this->assertSame($expected, $this->resolver->label('node', $path));
  }

  /**
   * Data provider for testLabel().
   *
   * @return array<string, array<int, string>>
   *   Test cases.
   */
  public static function dataProviderLabel(): array {
    return [
      'field' => ['title', 'Title'],
      'main property' => ['title.value', 'Title'],
      'reference' => ['uid.entity.mail', 'Authored by → Email'],
      'missing field' => ['field_missing', 'field_missing'],
    ];
  }

  /**
   * Tests the entity types that a filter can apply to.
   */
  public function testFilterableEntityTypes(): void {
    $entity_types = $this->resolver->filterableEntityTypes();

    $this->assertArrayHasKey('node', $entity_types);
    $this->assertArrayHasKey('entity_test_mul', $entity_types);
    $this->assertArrayNotHasKey('user_role', $entity_types, 'Config entity types are left out.');

    $labels = array_map(static fn(ContentEntityTypeInterface $entity_type): string => (string) $entity_type->getLabel(), array_values($entity_types));
    $sorted = $labels;
    natcasesort($sorted);
    $this->assertSame(array_values($sorted), $labels, 'The entity types are sorted by label.');
  }

  /**
   * Tests the tables and columns of an entity type.
   *
   * @param string $entity_type_id
   *   The entity type ID.
   * @param string $table
   *   The expected main table.
   * @param string $id
   *   The expected ID column.
   * @param string|null $langcode
   *   The expected langcode column.
   */
  #[DataProvider('dataProviderTables')]
  public function testTables(string $entity_type_id, string $table, string $id, ?string $langcode): void {
    $this->assertSame($table, $this->resolver->mainTable($entity_type_id));
    $this->assertSame($entity_type_id, $this->resolver->entityTypeOfTable($table));
    $this->assertSame($id, $this->resolver->idColumn($entity_type_id));
    $this->assertSame($langcode, $this->resolver->langcodeColumn($entity_type_id));
  }

  /**
   * Data provider for testTables().
   *
   * @return array<string, array<int, string|null>>
   *   Test cases.
   */
  public static function dataProviderTables(): array {
    return [
      'data table' => ['node', 'node_field_data', 'nid', 'langcode'],
      'base table only' => ['entity_test', 'entity_test', 'id', 'langcode'],
      'user' => ['user', 'users_field_data', 'uid', 'langcode'],
    ];
  }

  /**
   * Tests that a table of no filterable entity type has no entity type.
   */
  public function testEntityTypeOfOtherTable(): void {
    $this->assertNull($this->resolver->entityTypeOfTable('node__body'));
  }

}
