<?php

declare(strict_types=1);

namespace Drupal\Tests\testmode\Kernel;

use Drupal\Core\Form\FormState;
use Drupal\Core\Routing\RouteMatch;
use Drupal\testmode\Controller\TestmodeFilterController;
use Drupal\testmode\Form\SettingsForm;
use Drupal\testmode\Form\TestmodeFilterForm;
use Drupal\testmode\TestmodeFilterInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Route;

/**
 * Tests the settings page, the filter list and the filter form.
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
    $this->installConfig(['system', 'views', 'user', 'node', 'taxonomy']);
  }

  /**
   * Tests that the settings page shows the general settings and the filters.
   */
  public function testBuildSettingsForm(): void {
    $this->testmode->setSearchApiMaxItems(50);
    $this->testmode->enableTestMode();
    $this->setFilter('entity_test', ['views' => ['entity_test_view', 'media_*'], 'patterns' => ['[TEST%', '[QA%'], 'fields' => ['name', 'uuid']]);

    $form = $this->container->get('form_builder')->getForm(SettingsForm::class);

    $this->assertSame('testmode_config_form', $form['#form_id']);
    $this->assertSame(1, $form['general']['mode']['#default_value']);
    $this->assertSame(50, $form['general']['search_api_max_items']['#default_value']);
    $this->assertSame('entity.testmode_filter.add_page', $form['filters']['add']['#url']->getRouteName());

    $rows = $form['filters']['list']['table']['#rows'] ?? [];
    $this->assertSame(['node', 'taxonomy_term', 'entity_test', 'user'], array_keys($rows), 'The filters are sorted by label.');

    $this->assertSame('Test entity (entity_test)', (string) $rows['entity_test']['entity_type']);
    $this->assertSame('entity_test_view, media_*', (string) $rows['entity_test']['views']);
    $this->assertSame('[TEST%, [QA%', (string) $rows['entity_test']['patterns']);
    $this->assertSame('name, uuid', (string) $rows['entity_test']['fields']);
    $this->assertSame('Label', (string) $rows['node']['fields']);
    $this->assertSame('Terms overview', (string) $rows['taxonomy_term']['views']);
    $this->assertSame('mail', (string) $rows['user']['fields']);

    $this->setFilter('taxonomy_term', ['views' => ['taxonomy_term']]);
    $this->setFilter('node', ['patterns' => []]);

    $rows = $this->container->get('form_builder')->getForm(SettingsForm::class)['filters']['list']['table']['#rows'] ?? [];
    $this->assertSame('taxonomy_term and the terms overview', (string) $rows['taxonomy_term']['views']);
    $this->assertSame('None', (string) $rows['node']['patterns']);
  }

  /**
   * Tests that the settings page saves the general settings.
   */
  public function testSubmitSettingsForm(): void {
    $filters = array_keys($this->testmode->getFilters());

    $form_state = (new FormState())->setValues(['mode' => '1', 'search_api_max_items' => '25', 'op' => 'Save configuration']);
    $this->container->get('form_builder')->submitForm(SettingsForm::class, $form_state);

    $this->assertSame([], $form_state->getErrors());
    $this->assertTrue($this->testmode->isTestMode());
    $this->assertSame(25, $this->testmode->getSearchApiMaxItems());
    $this->assertSame($filters, array_keys($this->testmode->getFilters()), 'The settings page leaves the filters as they are.');

    $form_state = (new FormState())->setValues(['mode' => '0', 'search_api_max_items' => '0', 'op' => 'Save configuration']);
    $this->container->get('form_builder')->submitForm(SettingsForm::class, $form_state);

    $this->assertArrayHasKey('search_api_max_items', $form_state->getErrors());
    $this->assertSame(25, $this->testmode->getSearchApiMaxItems());
    $this->assertTrue($this->testmode->isTestMode(), 'An invalid submission changes nothing.');
  }

  /**
   * Tests that the add page lists the entity types without a filter.
   */
  public function testAddPage(): void {
    $controller = $this->container->get('class_resolver')->getInstanceFromDefinition(TestmodeFilterController::class);
    $items = $controller->addPage()['entity_types']['#items'];

    $this->assertArrayHasKey('entity_test', $items);
    $this->assertArrayHasKey('entity_test_mul', $items);
    $this->assertArrayNotHasKey('node', $items, 'An entity type with a filter is left out.');
    $this->assertArrayNotHasKey('user_role', $items, 'Config entity types are left out.');
    $this->assertSame('/admin/config/development/testmode/filter/add/entity_test', $items['entity_test']->getUrl()->toString());

    $this->assertSame('Add a filter for Test entity', (string) $controller->addTitle('entity_test'));

    $this->expectException(NotFoundHttpException::class);
    $controller->addTitle('user_role');
  }

  /**
   * Tests which entity types the add form accepts.
   *
   * @param string $entity_type_id
   *   The entity type ID in the route.
   * @param bool $found
   *   Whether the add form exists for the entity type.
   */
  #[DataProvider('dataProviderAddFormEntity')]
  public function testAddFormEntity(string $entity_type_id, bool $found): void {
    $form_object = $this->filterForm('add');
    $route_match = new RouteMatch('entity.testmode_filter.add_form', new Route('/add/{entity_type_id}'), [], ['entity_type_id' => $entity_type_id]);

    if (!$found) {
      $this->expectException(NotFoundHttpException::class);
    }

    $filter = $form_object->getEntityFromRouteMatch($route_match, 'testmode_filter');

    $this->assertInstanceOf(TestmodeFilterInterface::class, $filter);
    $this->assertTrue($filter->isNew());
    $this->assertSame($entity_type_id, $filter->id());
  }

  /**
   * Data provider for testAddFormEntity().
   *
   * @return array<string, array<int, mixed>>
   *   Test cases.
   */
  public static function dataProviderAddFormEntity(): array {
    return [
      'entity type without a filter' => ['entity_test', TRUE],
      'entity type with a filter' => ['node', FALSE],
      'config entity type' => ['user_role', FALSE],
      'missing entity type' => ['missing', FALSE],
    ];
  }

  /**
   * Tests the pickers and free text of the filter form.
   */
  public function testBuildFilterForm(): void {
    $this->setFilter('node', ['views' => ['content', 'media_*', 'future_view'], 'fields' => ['title', 'uu*']]);

    $form = $this->container->get('form_builder')->getForm($this->filterForm('edit', 'node'));

    $this->assertSame('Content (node)', (string) $form['entity_type']['#markup']);

    $view_options = $form['views']['#options'];
    $this->assertIsArray($view_options);
    $this->assertArrayNotHasKey('user_admin_people', $view_options, 'Views of other entity types are left out.');
    $this->assertSame('Content (content)', $view_options['content'] ?? NULL);
    $this->assertSame(['content'], $form['views']['#default_value']);
    $this->assertSame('media_*' . PHP_EOL . 'future_view', $form['views_other']['#default_value']);

    $this->assertSame('[TEST%', $form['patterns']['#default_value']);
    $this->assertTrue($form['patterns']['#required']);

    $field_options = $form['fields']['#options'];
    $this->assertIsArray($field_options);
    $this->assertArrayNotHasKey('nid', $field_options, 'Fields the patterns cannot match are left out.');
    $this->assertStringContainsString('label field', (string) ($field_options['title'] ?? ''));
    $this->assertSame(['title'], $form['fields']['#default_value']);
    $this->assertSame('uu*', $form['fields_other']['#default_value']);

    $settings = $form['settings'];
    $this->assertIsArray($settings);
    $this->assertArrayNotHasKey('overview', $settings, 'Content has no options of its own.');

    $form = $this->container->get('form_builder')->getForm($this->filterForm('edit', 'taxonomy_term'));

    $this->assertTrue($form['settings']['overview']['#default_value']);
    $this->assertTrue($form['settings']['#tree']);
  }

  /**
   * Tests that the filter form merges the pickers with the free text.
   */
  public function testSubmitFilterForm(): void {
    $form_state = (new FormState())->setValues([
      'views' => ['content' => 'content'],
      'views_other' => "content_*\r\n\ncontent\nmissing_*",
      'patterns' => " [TEST%\n[QA%",
      'fields' => ['title' => 'title'],
      'fields_other' => 'ti*',
      'op' => 'Save',
    ]);

    $this->container->get('form_builder')->submitForm($this->filterForm('edit', 'node'), $form_state);

    $this->assertSame([], $form_state->getErrors());

    $filter = $this->testmode->getFilter('node');
    $this->assertNotNull($filter);
    $this->assertSame(['content', 'content_*', 'missing_*'], $filter->getViews(), 'Checked views come first, without duplicates.');
    $this->assertSame(['[TEST%', '[QA%'], $filter->getPatterns());
    $this->assertSame(['title', 'ti*'], $filter->getFields());

    $messages = $this->container->get('messenger')->messagesByType('warning');
    $this->assertCount(1, $messages, 'Only a wildcard without a matching view gets a warning.');
    $this->assertSame('The wildcard <em class="placeholder">missing_*</em> matches no view yet.', (string) $messages[0]);

    // A programmatic submission unchecks a checkbox with NULL.
    $form_state = (new FormState())->setValues(['views_other' => 'term_view', 'patterns' => '[TEST%', 'settings' => ['overview' => NULL], 'op' => 'Save']);
    $this->container->get('form_builder')->submitForm($this->filterForm('edit', 'taxonomy_term'), $form_state);

    $this->assertSame([], $form_state->getErrors());
    $this->assertFalse($this->testmode->getFilter('taxonomy_term')?->getSetting('overview'));
    $this->assertSame(['term_view'], $this->testmode->getFilter('taxonomy_term')?->getViews());
  }

  /**
   * Tests the validation of the fields of the filter form.
   *
   * @param string $entity_type_id
   *   The entity type ID of the filter.
   * @param array<string, int|string> $fields
   *   The checked field options.
   * @param string $fields_other
   *   The free text of the fields.
   * @param array<string, string> $expected
   *   The expected errors, keyed by element.
   */
  #[DataProvider('dataProviderValidateFilterForm')]
  public function testValidateFilterForm(string $entity_type_id, array $fields, string $fields_other, array $expected): void {
    $this->setFilter($entity_type_id, ['patterns' => ['[TEST%']]);
    $before = $this->testmode->getFilter($entity_type_id)?->getFields();

    $form_state = (new FormState())->setValues(['patterns' => '[TEST%', 'fields' => $fields, 'fields_other' => $fields_other, 'op' => 'Save']);
    $this->container->get('form_builder')->submitForm($this->filterForm('edit', $entity_type_id), $form_state);

    // The reason is the message of an exception, so it is plain text.
    $errors = array_map(static fn($error): string => html_entity_decode((string) $error, ENT_QUOTES), $form_state->getErrors());
    $this->assertSame($expected, $errors);

    if ($expected !== []) {
      $this->assertSame($before, $this->testmode->getFilter($entity_type_id)?->getFields(), 'Invalid fields are not saved.');
    }
  }

  /**
   * Data provider for testValidateFilterForm().
   *
   * @return array<string, array<int, mixed>>
   *   Test cases.
   */
  public static function dataProviderValidateFilterForm(): array {
    return [
      'label field' => ['entity_test', [], '', []],
      'checked field' => ['entity_test', ['uuid' => 'uuid'], '', []],
      'wildcard' => ['entity_test', [], 'na*', []],
      'missing field' => ['entity_test', [], 'missing', ['fields_other' => 'The entity type "entity_test" has no field "missing".']],
      'wildcard without a match' => ['entity_test', [], 'zz*', ['fields_other' => 'The wildcard "zz*" matches no field of the entity type "entity_test" that the patterns can match.']],
      'unmatchable field' => ['entity_test', [], 'created', ['fields_other' => 'The field "created" of the entity type "entity_test" does not hold text.']],
      'no label field' => ['entity_test_no_label', [], '', ['fields_other' => 'The entity type "entity_test_no_label" has no label field, so it needs a field to match.']],
    ];
  }

  /**
   * Gets the filter form object for an operation.
   *
   * @param string $operation
   *   The operation: 'add' or 'edit'.
   * @param string|null $entity_type_id
   *   The entity type ID of the filter to edit, NULL for no entity.
   *
   * @return \Drupal\testmode\Form\TestmodeFilterForm
   *   The form object.
   */
  protected function filterForm(string $operation, ?string $entity_type_id = NULL): TestmodeFilterForm {
    $form_object = $this->container->get('entity_type.manager')->getFormObject('testmode_filter', $operation);

    if (!$form_object instanceof TestmodeFilterForm) {
      throw new \UnexpectedValueException('The filter form is not a TestmodeFilterForm.');
    }

    if ($entity_type_id !== NULL) {
      $form_object->setEntity($this->testmode->getOrCreateFilter($entity_type_id));
    }

    return $form_object;
  }

}
