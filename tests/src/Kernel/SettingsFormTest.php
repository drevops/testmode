<?php

declare(strict_types=1);

namespace Drupal\Tests\testmode\Kernel;

use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Form\FormState;
use Drupal\testmode\Form\SettingsForm;
use Drupal\testmode\PatternFilter;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the Testmode settings form.
 *
 * @group Testmode
 */
#[Group('Testmode')]
#[RunTestsInSeparateProcesses]
class SettingsFormTest extends TestmodeKernelTestBase {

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
    'entity_test',
    'testmode',
  ];

  /**
   * Tests that the form shows the saved settings of every entity type.
   */
  public function testBuildForm(): void {
    $this->testmode->setViews('node', ['content', 'node_view']);
    $this->testmode->setPatterns('node', ['[TEST%', '[QA%']);
    $this->testmode->setListTerm(FALSE);
    $this->testmode->setViews('entity_test', ['entity_test_view', 'other_view']);
    $this->testmode->setPatterns('entity_test', ['[TEST%']);
    $this->testmode->setField('entity_test_no_label', 'name');
    $this->testmode->setSearchApiMaxItems(50);
    $this->testmode->enableTestMode();

    $form = $this->container->get('form_builder')->getForm(SettingsForm::class);

    $this->assertSame('testmode_config_form', $form['#form_id']);
    $this->assertSame(1, $form['mode']['#default_value']);
    $this->assertSame(50, $form['search_api_max_items']['#default_value']);

    $element = $form['entity_types'];
    $this->assertTrue($element['#access']);
    $this->assertTrue($element['#open']);
    $this->assertTrue($element['#tree']);

    $ids = array_values(array_filter(array_map(strval(...), array_keys($element)), static fn(string $key): bool => !str_starts_with($key, '#')));
    foreach (['node', 'taxonomy_term', 'user', 'entity_test', 'entity_test_mul', 'entity_test_no_label'] as $entity_type_id) {
      $this->assertContains($entity_type_id, $ids);
    }
    $this->assertNotContains('entity_test_no_id', $ids, 'Entity types without SQL tables are not listed.');
    $this->assertNotContains('user_role', $ids, 'Config entity types are not listed.');

    $labels = array_map(static fn(string $id): string => (string) $element[$id]['#title'], $ids);
    $sorted = $labels;
    natcasesort($sorted);
    $this->assertSame(array_values($sorted), $labels, 'The entity types are sorted by label.');

    $this->assertSame('Content (node)', (string) $element['node']['#title']);
    $this->assertTrue($element['node']['#open']);
    $this->assertSame('content' . PHP_EOL . 'node_view', $element['node']['views']['#default_value']);
    $this->assertSame('[TEST%' . PHP_EOL . '[QA%', $element['node']['patterns']['#default_value']);
    $this->assertSame('', $element['node']['field']['#default_value']);
    $this->assertStringContainsString('Leave empty to match the <em class="placeholder">title</em> field.', (string) $element['node']['field']['#description']);

    $this->assertTrue($element['taxonomy_term']['#open'], 'An entity type with patterns is open.');
    $this->assertSame('', $element['taxonomy_term']['views']['#default_value']);
    $this->assertFalse($element['taxonomy_term']['list_term']['#default_value']);
    $this->assertSame(['list_term'], $element['taxonomy_term']['list_term']['#parents']);

    $this->assertSame('user_admin_people', $element['user']['views']['#default_value']);
    $this->assertSame('%example%', $element['user']['patterns']['#default_value']);
    $this->assertSame('mail', $element['user']['field']['#default_value']);

    $this->assertTrue($element['entity_test']['#open']);
    $this->assertSame('entity_test_view' . PHP_EOL . 'other_view', $element['entity_test']['views']['#default_value']);

    $this->assertFalse($element['entity_test_mul']['#open']);
    $this->assertSame('', $element['entity_test_mul']['views']['#default_value']);

    $this->assertTrue($element['entity_test_no_label']['#open']);
    $this->assertSame('name', $element['entity_test_no_label']['field']['#default_value']);
    $this->assertStringContainsString('The entity type has no label field', (string) $element['entity_test_no_label']['field']['#description']);

    $this->testmode->disableTestMode();

    $form = $this->container->get('form_builder')->getForm(SettingsForm::class);

    $this->assertSame(0, $form['mode']['#default_value']);
  }

  /**
   * Tests that the section is hidden without entity types.
   */
  public function testBuildFormWithoutEntityTypes(): void {
    $entity_type_manager = $this->createMock(EntityTypeManagerInterface::class);
    $entity_type_manager->method('getDefinitions')->willReturn([]);

    $form_object = new SettingsForm(
      $this->container->get('config.factory'),
      $this->container->get('config.typed'),
      $this->testmode,
      $this->service(PatternFilter::class),
      $entity_type_manager,
    );
    $form_object->setStringTranslation($this->container->get('string_translation'));

    $form = $form_object->buildForm([], new FormState());

    $this->assertFalse($form['entity_types']['#access']);
    $this->assertArrayNotHasKey('taxonomy_term', $form['entity_types']);
  }

  /**
   * Tests that a submission saves the settings and the mode.
   */
  public function testSubmitForm(): void {
    $this->testmode->setViews('entity_test_mul', ['stale_view']);
    $this->testmode->setPatterns('removed_type', ['[KEEP%']);

    $form_state = (new FormState())->setValues([
      'mode' => '1',
      'list_term' => NULL,
      'search_api_max_items' => '50',
      'entity_types' => [
        'node' => ['views' => "content\r\nnode_view\n", 'patterns' => "[TEST%\n[QA%", 'field' => ''],
        'taxonomy_term' => ['views' => '', 'patterns' => '', 'field' => ''],
        'user' => ['views' => "  user_admin_people  \n\n", 'patterns' => '%@example.com', 'field' => ' mail '],
        'entity_test' => ['views' => "entity_test_view\r\n\nother_view", 'patterns' => ' [TEST% ', 'field' => ''],
        'entity_test_mul' => ['views' => '', 'patterns' => '', 'field' => ''],
        'entity_test_no_label' => ['views' => 'no_label_view', 'patterns' => '[TEST%', 'field' => ' name '],
        'removed_type' => ['views' => 'ignored', 'patterns' => '', 'field' => ''],
      ],
      'op' => 'Save configuration',
    ]);

    $this->container->get('form_builder')->submitForm(SettingsForm::class, $form_state);

    $this->assertSame([], $form_state->getErrors());
    $this->assertTrue($this->testmode->isTestMode());
    // A programmatic submission unchecks a checkbox with NULL.
    $this->assertFalse($this->testmode->getListTerm());
    $this->assertSame(50, $this->testmode->getSearchApiMaxItems());

    $entity_types = $this->config('testmode.settings')->get('entity_types');
    $this->assertIsArray($entity_types);
    ksort($entity_types);
    $this->assertSame([
      'entity_test' => ['views' => ['entity_test_view', 'other_view'], 'patterns' => ['[TEST%'], 'field' => ''],
      'entity_test_no_label' => ['views' => ['no_label_view'], 'patterns' => ['[TEST%'], 'field' => 'name'],
      'node' => ['views' => ['content', 'node_view'], 'patterns' => ['[TEST%', '[QA%'], 'field' => ''],
      'removed_type' => ['views' => [], 'patterns' => ['[KEEP%'], 'field' => ''],
      'user' => ['views' => ['user_admin_people'], 'patterns' => ['%@example.com'], 'field' => 'mail'],
    ], $entity_types, 'Emptied entity types are removed, and entity types that are not in the form are kept.');
  }

  /**
   * Tests a direct submission whose form state holds no entity type values.
   */
  public function testSubmitFormWithoutValues(): void {
    $entity_types = $this->config('testmode.settings')->get('entity_types');

    $form_object = $this->container->get('class_resolver')->getInstanceFromDefinition(SettingsForm::class);

    $form = [];
    $form_state = (new FormState())->setValues(['mode' => '1']);
    $form_object->submitForm($form, $form_state);

    $this->assertTrue($this->testmode->isTestMode());
    $this->assertFalse($this->testmode->getListTerm());
    $this->assertSame(100, $this->testmode->getSearchApiMaxItems());
    $this->assertSame($entity_types, $this->config('testmode.settings')->get('entity_types'), 'Entity types without submitted values keep their settings.');
  }

  /**
   * Tests that the form rejects a Search API item limit below 1.
   */
  public function testSubmitFormRejectsZeroLimit(): void {
    $form_state = (new FormState())->setValues(['mode' => '0', 'search_api_max_items' => '0', 'op' => 'Save configuration']);

    $this->container->get('form_builder')->submitForm(SettingsForm::class, $form_state);

    $this->assertArrayHasKey('search_api_max_items', $form_state->getErrors());
    $this->assertSame(100, $this->testmode->getSearchApiMaxItems());
  }

  /**
   * Tests the validation of the settings of an entity type.
   *
   * @param string $entity_type_id
   *   The entity type ID.
   * @param array<string, string> $values
   *   The submitted views, patterns and field of the entity type.
   * @param string|null $expected
   *   The expected error, NULL when the values are valid.
   */
  #[DataProvider('dataProviderValidateForm')]
  public function testValidateForm(string $entity_type_id, array $values, ?string $expected): void {
    $installed = $this->config('testmode.settings')->get('entity_types');

    $form_state = (new FormState())->setValues([
      'mode' => '0',
      'entity_types' => [$entity_type_id => $values],
      'op' => 'Save configuration',
    ]);

    $this->container->get('form_builder')->submitForm(SettingsForm::class, $form_state);

    // The reason is escaped as a placeholder value.
    $errors = array_map(static fn($error): string => html_entity_decode((string) $error, ENT_QUOTES), $form_state->getErrors());

    if ($expected === NULL) {
      $this->assertSame([], $errors);

      return;
    }

    $this->assertSame(['entity_types][' . $entity_type_id . '][field' => $expected], $errors);
    $this->assertSame($installed, $this->config('testmode.settings')->get('entity_types'), 'Invalid settings are not saved.');
  }

  /**
   * Data provider for testValidateForm().
   *
   * @return array<string, array<int, mixed>>
   *   Test cases.
   */
  public static function dataProviderValidateForm(): array {
    return [
      'label field' => ['entity_test', ['views' => 'view', 'patterns' => '[TEST%', 'field' => ''], NULL],
      'text field' => ['entity_test', ['views' => 'view', 'patterns' => '[TEST%', 'field' => 'uuid'], NULL],
      'user mail' => ['user', ['views' => 'view', 'patterns' => '%@example.com', 'field' => 'mail'], NULL],
      'empty values' => ['entity_test_no_label', ['views' => ' ', 'patterns' => '', 'field' => ''], NULL],
      'no label field' => [
        'entity_test_no_label',
        ['views' => 'view', 'patterns' => '', 'field' => ''],
        'The views of Entity Test without label cannot be filtered: The entity type "entity_test_no_label" has no label field, so it needs a field to match.',
      ],
      'missing field' => [
        'node',
        ['views' => '', 'patterns' => '[TEST%', 'field' => 'missing'],
        'The views of Content cannot be filtered: The entity type "node" has no field "missing".',
      ],
      'field only' => [
        'entity_test',
        ['views' => '', 'patterns' => '', 'field' => 'created'],
        'The views of Test entity cannot be filtered: The field "created" of the entity type "entity_test" does not hold text.',
      ],
    ];
  }

}
