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
  protected static $modules = ['system', 'user', 'field', 'text', 'entity_test', 'testmode'];

  /**
   * Tests that the form shows the saved settings.
   */
  public function testBuildForm(): void {
    $this->testmode->setNodeViews(['content', 'node_view']);
    $this->testmode->setTermViews(['term_view']);
    $this->testmode->setUserViews(['user_admin_people']);
    $this->testmode->setListTerm(FALSE);
    $this->testmode->setNodePatterns(['[TEST%', '[QA%']);
    $this->testmode->setTermPatterns(['[TERM%']);
    $this->testmode->setUserPatterns(['%@example.com']);
    $this->testmode->setSearchApiMaxItems(50);
    $this->testmode->enableTestMode();

    $form = $this->container->get('form_builder')->getForm(SettingsForm::class);

    $this->assertSame('testmode_config_form', $form['#form_id']);
    $this->assertSame(1, $form['mode']['#default_value']);
    $this->assertSame('content' . PHP_EOL . 'node_view', $form['lists']['views_node']['#default_value']);
    $this->assertSame('term_view', $form['lists']['views_term']['#default_value']);
    $this->assertSame('user_admin_people', $form['lists']['views_user']['#default_value']);
    $this->assertFalse($form['lists']['list_term']['#default_value']);
    $this->assertSame(50, $form['lists']['search_api_max_items']['#default_value']);
    $this->assertSame('[TEST%' . PHP_EOL . '[QA%', $form['patterns']['pattern_node']['#default_value']);
    $this->assertSame('[TERM%', $form['patterns']['pattern_term']['#default_value']);
    $this->assertSame('%@example.com', $form['patterns']['pattern_user']['#default_value']);

    $this->testmode->disableTestMode();

    $form = $this->container->get('form_builder')->getForm(SettingsForm::class);

    $this->assertSame(0, $form['mode']['#default_value']);
  }

  /**
   * Tests that a submission saves the settings and the mode.
   *
   * @param array<string, mixed> $values
   *   The submitted values.
   * @param array<string, mixed> $expected
   *   The expected getter results, keyed by getter name.
   */
  #[DataProvider('dataProviderSubmitForm')]
  public function testSubmitForm(array $values, array $expected): void {
    $form_state = (new FormState())->setValues($values + ['op' => 'Save configuration']);

    $this->container->get('form_builder')->submitForm(SettingsForm::class, $form_state);

    $this->assertSame([], $form_state->getErrors());

    foreach ($expected as $getter => $value) {
      $this->assertSame($value, $this->testmode->{$getter}(), sprintf('%s() returns the submitted value.', $getter));
    }
  }

  /**
   * Data provider for testSubmitForm().
   *
   * @return array<string, array<int, mixed>>
   *   Test cases.
   */
  public static function dataProviderSubmitForm(): array {
    return [
      'enabled with lists' => [
        [
          'mode' => '1',
          'views_node' => "content\r\nnode_view\n",
          'views_term' => 'term_view',
          'views_user' => "  user_admin_people  \n\n",
          'list_term' => 1,
          'search_api_max_items' => '50',
          'pattern_node' => "[TEST%\n[QA%",
          'pattern_term' => '[TERM%',
          'pattern_user' => '%@example.com',
        ],
        [
          'isTestMode' => TRUE,
          'getNodeViews' => ['content', 'node_view'],
          'getTermViews' => ['term_view'],
          'getUserViews' => ['user_admin_people'],
          'getListTerm' => TRUE,
          'getSearchApiMaxItems' => 50,
          'getNodePatterns' => ['[TEST%', '[QA%'],
          'getTermPatterns' => ['[TERM%'],
          'getUserPatterns' => ['%@example.com'],
        ],
      ],
      'disabled with empty lists' => [
        [
          'mode' => '0',
          'views_node' => '',
          'views_term' => '',
          'views_user' => "\n",
          // A programmatic submission unchecks a checkbox with NULL; any other
          // value checks it.
          'list_term' => NULL,
          'search_api_max_items' => '1',
          'pattern_node' => '',
          'pattern_term' => '',
          'pattern_user' => '',
        ],
        [
          'isTestMode' => FALSE,
          'getNodeViews' => [],
          'getTermViews' => [],
          'getUserViews' => [],
          'getListTerm' => FALSE,
          'getSearchApiMaxItems' => 1,
          'getNodePatterns' => [],
          'getTermPatterns' => [],
          'getUserPatterns' => [],
        ],
      ],
    ];
  }

  /**
   * Tests a direct submission whose form state holds no list values.
   */
  public function testSubmitFormWithoutValues(): void {
    $form_object = $this->container->get('class_resolver')->getInstanceFromDefinition(SettingsForm::class);

    $form = [];
    $form_state = (new FormState())->setValues(['mode' => '1']);
    $form_object->submitForm($form, $form_state);

    $this->assertTrue($this->testmode->isTestMode());
    $this->assertSame([], $this->testmode->getNodeViews());
    $this->assertSame([], $this->testmode->getTermViews());
    $this->assertFalse($this->testmode->getListTerm());
    $this->assertSame([], $this->testmode->getUserViews());
    $this->assertSame([], $this->testmode->getNodePatterns());
    $this->assertSame([], $this->testmode->getTermPatterns());
    $this->assertSame([], $this->testmode->getUserPatterns());
    $this->assertSame(100, $this->testmode->getSearchApiMaxItems());
    $this->assertSame(['node', 'taxonomy_term', 'user'], $this->testmode->getEntityTypeIds());
  }

  /**
   * Tests that the form shows the settings of the other entity types.
   */
  public function testBuildFormEntityTypes(): void {
    $form = $this->container->get('form_builder')->getForm(SettingsForm::class);

    $this->assertTrue($form['entity_types']['#access']);
    $this->assertFalse($form['entity_types']['#open'], 'The section is closed while no other entity type has settings.');
    $this->assertTrue($form['entity_types']['#tree']);

    $this->testmode->setViews('entity_test', ['entity_test_view', 'other_view']);
    $this->testmode->setPatterns('entity_test', ['[TEST%']);
    $this->testmode->setField('entity_test_no_label', 'name');

    $form = $this->container->get('form_builder')->getForm(SettingsForm::class);
    $element = $form['entity_types'];

    $this->assertTrue($element['#open']);

    $ids = array_values(array_filter(array_map(strval(...), array_keys($element)), static fn(string $key): bool => !str_starts_with($key, '#')));
    $this->assertContains('entity_test', $ids);
    $this->assertContains('entity_test_mul', $ids);
    $this->assertContains('entity_test_no_label', $ids);
    $this->assertNotContains('user', $ids, 'Built-in entity types have their own fields.');
    $this->assertNotContains('entity_test_no_id', $ids, 'Entity types without SQL tables are not listed.');
    $this->assertNotContains('user_role', $ids, 'Config entity types are not listed.');

    $labels = array_map(static fn(string $id): string => (string) $element[$id]['#title'], $ids);
    $sorted = $labels;
    natcasesort($sorted);
    $this->assertSame(array_values($sorted), $labels, 'The entity types are sorted by label.');

    $this->assertSame('Test entity (entity_test)', (string) $element['entity_test']['#title']);
    $this->assertTrue($element['entity_test']['#open']);
    $this->assertSame('entity_test_view' . PHP_EOL . 'other_view', $element['entity_test']['views']['#default_value']);
    $this->assertSame('[TEST%', $element['entity_test']['patterns']['#default_value']);
    $this->assertSame('', $element['entity_test']['field']['#default_value']);
    $this->assertStringContainsString('Leave empty to match the <em class="placeholder">name</em> field.', (string) $element['entity_test']['field']['#description']);

    $this->assertFalse($element['entity_test_mul']['#open']);
    $this->assertSame('', $element['entity_test_mul']['views']['#default_value']);

    $this->assertTrue($element['entity_test_no_label']['#open']);
    $this->assertSame('name', $element['entity_test_no_label']['field']['#default_value']);
    $this->assertStringContainsString('The entity type has no label field', (string) $element['entity_test_no_label']['field']['#description']);
  }

  /**
   * Tests that the section is hidden without other entity types.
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
  }

  /**
   * Tests that a submission saves the settings of the other entity types.
   */
  public function testSubmitFormEntityTypes(): void {
    $this->testmode->setViews('entity_test_mul', ['stale_view']);
    $this->testmode->setPatterns('removed_type', ['[KEEP%']);

    $form_state = (new FormState())->setValues([
      'mode' => '0',
      'entity_types' => [
        'entity_test' => ['views' => "entity_test_view\r\n\nother_view", 'patterns' => ' [TEST% ', 'field' => ''],
        'entity_test_mul' => ['views' => '', 'patterns' => '', 'field' => ''],
        'entity_test_no_label' => ['views' => 'no_label_view', 'patterns' => '[TEST%', 'field' => ' name '],
        'removed_type' => ['views' => 'ignored', 'patterns' => '', 'field' => ''],
      ],
      'op' => 'Save configuration',
    ]);

    $this->container->get('form_builder')->submitForm(SettingsForm::class, $form_state);

    $this->assertSame([], $form_state->getErrors());
    // The form saves the entity types in the order of their labels.
    $this->assertSame([
      'removed_type' => ['views' => [], 'patterns' => ['[KEEP%'], 'field' => ''],
      'entity_test_no_label' => ['views' => ['no_label_view'], 'patterns' => ['[TEST%'], 'field' => 'name'],
      'entity_test' => ['views' => ['entity_test_view', 'other_view'], 'patterns' => ['[TEST%'], 'field' => ''],
    ], $this->config('testmode.settings')->get('entity_types'), 'Emptied entity types are removed, and entity types that are not in the form are kept.');
  }

  /**
   * Tests the validation of the settings of the other entity types.
   *
   * @param string $entity_type_id
   *   The entity type ID.
   * @param array<string, string> $values
   *   The submitted views, patterns and field of the entity type.
   * @param string|null $expected
   *   The expected error, NULL when the values are valid.
   */
  #[DataProvider('dataProviderValidateFormEntityTypes')]
  public function testValidateFormEntityTypes(string $entity_type_id, array $values, ?string $expected): void {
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
    $this->assertSame([], $this->config('testmode.settings')->get('entity_types'), 'Invalid settings are not saved.');
  }

  /**
   * Data provider for testValidateFormEntityTypes().
   *
   * @return array<string, array<int, mixed>>
   *   Test cases.
   */
  public static function dataProviderValidateFormEntityTypes(): array {
    return [
      'label field' => ['entity_test', ['views' => 'view', 'patterns' => '[TEST%', 'field' => ''], NULL],
      'text field' => ['entity_test', ['views' => 'view', 'patterns' => '[TEST%', 'field' => 'uuid'], NULL],
      'empty values' => ['entity_test_no_label', ['views' => ' ', 'patterns' => '', 'field' => ''], NULL],
      'no label field' => [
        'entity_test_no_label',
        ['views' => 'view', 'patterns' => '', 'field' => ''],
        'The views of Entity Test without label cannot be filtered: The entity type "entity_test_no_label" has no label field, so it needs a field to match.',
      ],
      'missing field' => [
        'entity_test',
        ['views' => '', 'patterns' => '[TEST%', 'field' => 'missing'],
        'The views of Test entity cannot be filtered: The entity type "entity_test" has no field "missing".',
      ],
      'field only' => [
        'entity_test',
        ['views' => '', 'patterns' => '', 'field' => 'created'],
        'The views of Test entity cannot be filtered: The field "created" of the entity type "entity_test" does not hold text.',
      ],
    ];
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

}
