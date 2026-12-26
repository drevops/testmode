<?php

declare(strict_types=1);

namespace Drupal\Tests\testmode\Kernel;

use Drupal\Core\Form\FormState;
use Drupal\Core\Routing\RouteMatch;
use Drupal\Tests\user\Traits\UserCreationTrait;
use Drupal\node\Entity\Node;
use Drupal\node\Entity\NodeType;
use Drupal\testmode\ConfigOverride;
use Drupal\testmode\Controller\FieldAutocompleteController;
use Drupal\testmode\Entity\TestmodeFilter;
use Drupal\testmode\Form\SettingsForm;
use Drupal\testmode\Form\TestmodeFilterForm;
use Drupal\user\Entity\User;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Route;

/**
 * Tests the settings page, the filter list and the filter form.
 *
 * @group Testmode
 */
#[Group('Testmode')]
#[RunTestsInSeparateProcesses]
class SettingsFormTest extends TestmodeKernelTestBase {

  use UserCreationTrait;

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
    $this->installSchema('user', ['users_data']);
    $this->installConfig(['system', 'views', 'user', 'node', 'taxonomy']);

    NodeType::create(['type' => 'article', 'name' => 'Article'])->save();
    NodeType::create(['type' => 'page', 'name' => 'Basic page'])->save();
  }

  /**
   * Tests that the settings page shows the general settings and the filters.
   */
  public function testBuildSettingsForm(): void {
    $this->setUpCurrentUser([], ['administer site configuration']);
    $this->testmode->setSearchApiMaxItems(50);
    $this->testmode->enableTestMode();
    $this->saveFilter('qa_pages', 'node', [['type', '=', ['page']], ['uid.entity.mail', 'LIKE', ['%@qa.test', '%@qa.dev']]], ['include' => ['*'], 'exclude' => ['content'], 'label' => 'QA pages']);
    $this->saveFilter('off', 'node', [['title', 'LIKE', ['x']]], ['status' => FALSE, 'label' => 'Off']);

    $form = $this->container->get('form_builder')->getForm(SettingsForm::class);

    $this->assertSame('testmode_config_form', $form['#form_id']);
    $this->assertSame(1, $form['general']['mode']['#default_value']);
    $this->assertSame(50, $form['general']['search_api_max_items']['#default_value']);
    $this->assertArrayNotHasKey('#theme', $form['drift'], 'No filter has problems.');

    $rows = $form['filters']['list']['table']['#rows'] ?? [];
    $this->assertSame(['off', 'qa_pages', 'node_title', 'taxonomy_term_name', 'user_mail'], array_keys($rows), 'The filters are sorted by label.');

    $this->assertSame('Content', (string) $rows['qa_pages']['entity_type']);
    $this->assertSame('All Content views except content', $rows['qa_pages']['applies_to']);
    $this->assertSame(['Content type is Basic page', 'Authored by → Email matches pattern %@qa.test or %@qa.dev'], $rows['qa_pages']['conditions']['data']['#items']);
    $this->assertSame('Enabled', (string) $rows['qa_pages']['status']['data']['#markup']);
    $this->assertSame('Disabled', (string) $rows['off']['status']['data']['#markup']);
    $this->assertSame('content', $rows['node_title']['applies_to']);
    $this->assertSame('The terms overview page', $rows['taxonomy_term_name']['applies_to']);
    $this->assertArrayHasKey('duplicate', $rows['qa_pages']['operations']['data']['#links']);
  }

  /**
   * Tests the read-only list of config overrides on the settings page.
   *
   * @param bool $mode
   *   Whether test mode is on.
   * @param mixed $overrides
   *   The value of the overrides setting.
   * @param list<array{0: string, 1: string, 2: string}> $expected
   *   The expected rows, or an empty array when the list is hidden.
   */
  #[DataProvider('dataProviderConfigOverrides')]
  public function testConfigOverrides(bool $mode, mixed $overrides, array $expected): void {
    $this->setSetting(ConfigOverride::SETTINGS_KEY, $overrides);
    $this->testmode->toggleTestMode($mode);

    $form = $this->container->get('form_builder')->getForm(SettingsForm::class);

    if ($expected === []) {
      $this->assertArrayNotHasKey('#type', $form['config_overrides']);

      return;
    }

    $this->assertSame('details', $form['config_overrides']['#type']);
    $this->assertStringContainsString(ConfigOverride::SETTINGS_KEY, (string) $form['config_overrides']['#description']);
    $this->assertSame($expected, $form['config_overrides']['table']['#rows']);
  }

  /**
   * Data provider for testConfigOverrides().
   *
   * @return array<string, array<int, mixed>>
   *   Test cases.
   */
  public static function dataProviderConfigOverrides(): array {
    $overrides = [
      'system.site' => ['mail' => 'qa@example.com', 'page' => ['front' => '/qa']],
      'honeypot.settings' => ['time_limit' => 0, 'protect_all_forms' => FALSE, 'form_settings' => ['user_register_form' => TRUE]],
      'system.performance' => ['css' => ['preprocess' => NULL], 'stale' => [], 'list' => ['a', 'b']],
    ];

    return [
      'test mode on' => [
        TRUE,
        $overrides,
        [
          ['system.site', 'mail', '"qa@example.com"'],
          ['system.site', 'page.front', '"/qa"'],
          ['honeypot.settings', 'time_limit', '0'],
          ['honeypot.settings', 'protect_all_forms', 'false'],
          ['honeypot.settings', 'form_settings.user_register_form', 'true'],
          ['system.performance', 'css.preprocess', 'null'],
          ['system.performance', 'stale', '[]'],
          ['system.performance', 'list', '["a","b"]'],
        ],
      ],
      'test mode off' => [FALSE, $overrides, []],
      'test mode on, no overrides' => [TRUE, NULL, []],
    ];
  }

  /**
   * Tests that the settings page warns about filters with problems.
   *
   * @param array<int, array{0: string, 1: string}> $conditions
   *   The conditions of the filter as [field, values] pairs.
   * @param string $type
   *   The expected message type.
   * @param string $status
   *   The expected status of the filter in the list.
   */
  #[DataProvider('dataProviderDrift')]
  public function testDrift(array $conditions, string $type, string $status): void {
    $this->saveFilter('drifted', 'node', array_map(static fn(array $condition): array => [$condition[0], '=', [$condition[1]]], $conditions), ['label' => 'Drifted']);

    $form = $this->container->get('form_builder')->getForm(SettingsForm::class);

    $this->assertSame([$type], array_keys($form['drift']['#message_list']));
    $this->assertStringContainsString('Drifted</a>', (string) $form['drift']['#message_list'][$type][0]);
    $this->assertSame($status, (string) $form['filters']['list']['table']['#rows']['drifted']['status']['data']['summary']['#markup']);
  }

  /**
   * Data provider for testDrift().
   *
   * @return array<string, array<int, mixed>>
   *   Test cases.
   */
  public static function dataProviderDrift(): array {
    return [
      'missing field' => [[['field_code', 'QA-1']], 'error', '1 problem'],
      'missing bundle' => [[['type', 'event'], ['type', 'blog']], 'warning', '2 problems'],
    ];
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
   * Tests that a $config[...] override stays out of the stored settings.
   *
   * @param string|null $submitted
   *   The submitted item limit, or NULL to submit the default value.
   * @param int $expected
   *   The expected stored item limit.
   */
  #[DataProvider('dataProviderSubmitOverriddenSettings')]
  public function testSubmitOverriddenSettings(?string $submitted, int $expected): void {
    $this->testmode->setSearchApiMaxItems(70);
    $form = $this->container->get('form_builder')->getForm(SettingsForm::class);
    $this->assertStringNotContainsString('override', (string) $form['general']['search_api_max_items']['#description']);

    $GLOBALS['config']['testmode.settings']['search_api_max_items'] = 5;
    $this->container->get('config.factory')->reset('testmode.settings');

    $form = $this->container->get('form_builder')->getForm(SettingsForm::class);
    $element = $form['general']['search_api_max_items'];
    $this->assertSame(70, $element['#default_value']);
    $this->assertStringContainsString('A configuration override sets the limit to 5', (string) $element['#description']);

    $form_state = (new FormState())->setValues(['mode' => '1', 'search_api_max_items' => $submitted ?? (string) $element['#default_value'], 'op' => 'Save configuration']);
    $this->container->get('form_builder')->submitForm(SettingsForm::class, $form_state);

    $this->assertSame([], $form_state->getErrors());
    $this->assertTrue($this->testmode->isTestMode());
    $this->assertSame($expected, $this->config('testmode.settings')->getRawData()['search_api_max_items']);
    $this->assertSame(5, $this->testmode->getSearchApiMaxItems(), 'The override still applies.');
  }

  /**
   * Data provider for testSubmitOverriddenSettings().
   *
   * @return array<string, array<int, mixed>>
   *   Test cases.
   */
  public static function dataProviderSubmitOverriddenSettings(): array {
    return [
      'unchanged limit' => [NULL, 70],
      'changed limit' => ['25', 25],
    ];
  }

  /**
   * Tests the add form before an entity type is chosen.
   */
  public function testBuildAddForm(): void {
    $form = $this->container->get('form_builder')->getForm($this->filterForm('add'));

    $this->assertSame('select', $form['entity_type']['#type']);
    $this->assertSame('Content (node)', $form['entity_type']['#options']['node']);
    $this->assertArrayNotHasKey('user_role', $form['entity_type']['#options'], 'Config entity types are left out.');
    $this->assertFalse($form['id']['#disabled']);
    $this->assertArrayHasKey('empty', $form['settings']);
    $this->assertArrayNotHasKey('applies_to', $form['settings']);
  }

  /**
   * Tests the edit form of a filter.
   */
  public function testBuildEditForm(): void {
    $author = User::create(['name' => 'qa', 'mail' => 'qa@example.com']);
    $author->save();
    $this->saveFilter('node_title', 'node', [['title', 'LIKE', ['[TEST%']], ['type', '=', ['page', 'landing']], ['field_gone', 'LIKE', ['x']], ['uid', '=', [(string) $author->id()]], ['uid', '!=', ['999']], ['created', 'NEWER', ['-1 day']], ['title', 'EMPTY', []]], ['include' => ['content', 'media_*'], 'exclude' => ['frontpage'], 'label' => 'Test content']);

    $form = $this->container->get('form_builder')->getForm($this->filterForm('edit', 'node_title'));

    $this->assertSame('item', $form['entity_type']['#type']);
    $this->assertSame('Content (node)', (string) $form['entity_type']['#markup']);
    $this->assertTrue($form['id']['#disabled'], 'The machine name of a saved filter is fixed.');

    $applies_to = $form['settings']['applies_to'];
    $this->assertSame('Content (content)', $applies_to['views']['#options']['content']);
    $this->assertSame(['content'], $applies_to['views']['#default_value']);
    $this->assertSame('media_*', $applies_to['views_other']['#default_value']);
    $this->assertSame('frontpage', $applies_to['exclude']['#default_value']);
    $this->assertFalse($applies_to['terms_overview']['#access'], 'Only taxonomy term filters show the terms overview option.');
    $this->assertStringContainsString('content', (string) $applies_to['applies_now']['summary']['#markup']);
    $this->assertStringContainsString('media_*', (string) $applies_to['applies_now']['unmatched']['#markup']);

    $conditions = $form['settings']['conditions_fieldset']['conditions'];
    $this->assertSame('title', $conditions[0]['field']['#default_value']);
    $this->assertSame('testmode.field_autocomplete', $conditions[0]['field']['#autocomplete_route_name']);
    $this->assertSame(['entity_type_id' => 'node'], $conditions[0]['field']['#autocomplete_route_parameters']);
    $this->assertSame('Title', $conditions[0]['field']['#description']);
    $this->assertSame('textarea', $conditions[0]['values']['#type']);
    $this->assertSame('[TEST%', $conditions[0]['values']['#default_value']);
    $this->assertArrayHasKey('and_1', $conditions);
    $this->assertSame('checkboxes', $conditions[1]['values']['#type'], 'A bundle field with "is" gets checkboxes.');
    $this->assertSame(['v:page', 'v:landing'], $conditions[1]['values']['#default_value']);
    $this->assertSame('landing (missing)', $conditions[1]['values']['#options']['v:landing'], 'A stored value without a bundle stays selectable.');
    $this->assertSame('testmode_applies_now', $applies_to['views']['#ajax']['trigger_as']['name']);
    $this->assertSame('::appliesNowCallback', $form['refresh_applies_now']['#ajax']['callback'], 'The listings summary has a button whose callback returns only the summary.');
    $this->assertSame('Content has no field "field_gone".', $conditions[2]['field']['#description'], 'A path that does not resolve says why.');
    $this->assertSame('entity_autocomplete', $conditions[3]['values']['#type'], 'A reference with "is" gets an entity autocomplete.');
    $this->assertSame('user', $conditions[3]['values']['#target_type']);
    $this->assertSame([(string) $author->id()], array_map(static fn($entity): string => (string) $entity->id(), $conditions[3]['values']['#default_value']));
    $this->assertSame('textarea', $conditions[4]['values']['#type'], 'An ID without an entity keeps the text box, so it is not lost.');
    $this->assertArrayHasKey('CONTAINS', $conditions[0]['operator']['#options'], 'A text field offers the text operators.');
    $this->assertArrayNotHasKey('NEWER', $conditions[0]['operator']['#options']);
    $this->assertSame(['NEWER', 'OLDER', 'NOT EMPTY', 'EMPTY'], array_keys($conditions[5]['operator']['#options']), 'A timestamp offers the time operators.');
    $this->assertSame('textfield', $conditions[5]['values']['#type']);
    $this->assertSame('-1 day', $conditions[5]['values']['#default_value']);
    $this->assertSame('No values needed.', (string) $conditions[6]['values']['#markup']);
  }

  /**
   * Tests saving a new filter.
   */
  public function testSubmitAddForm(): void {
    $form_state = $this->filterFormState('node', [
      ['field' => 'type', 'operator' => '=', 'values' => []],
      ['field' => 'title', 'operator' => 'LIKE', 'values' => []],
    ]);
    $form_state->setValues([
      'label' => 'QA pages',
      'id' => 'qa_pages',
      'status' => 1,
      'entity_type' => 'node',
      'views' => ['content' => 'content'],
      'views_other' => "media_*\r\n\ncontent",
      'exclude' => 'frontpage',
      'conditions' => [
        0 => ['field' => 'type', 'operator' => '=', 'values' => ['v:page' => 'v:page']],
        1 => ['field' => 'title', 'operator' => 'LIKE', 'values' => "QA-%\n[QA%"],
      ],
      'op' => 'Save',
    ]);

    $this->container->get('form_builder')->submitForm($this->filterForm('add'), $form_state);

    $this->assertSame([], $form_state->getErrors());

    $filter = TestmodeFilter::load('qa_pages');
    $this->assertNotNull($filter);
    $this->assertSame('QA pages', $filter->label());
    $this->assertSame('node', $filter->getTargetEntityTypeId());
    $this->assertSame(['content', 'media_*'], $filter->getInclude(), 'Checked views come first, without duplicates.');
    $this->assertSame(['frontpage'], $filter->getExclude());
    $this->assertSame([
      ['field' => 'type', 'operator' => '=', 'values' => ['page']],
      ['field' => 'title', 'operator' => 'LIKE', 'values' => ['QA-%', '[QA%']],
    ], $filter->getConditions());

    $this->assertSame('Saved the <em class="placeholder">QA pages</em> filter.', (string) $this->container->get('messenger')->messagesByType('status')[0]);
  }

  /**
   * Tests the validation of the conditions.
   *
   * @param list<array{field: string, operator: string, values: mixed}> $conditions
   *   The submitted conditions.
   * @param array<string, string> $expected
   *   The expected errors, keyed by element.
   */
  #[DataProvider('dataProviderValidateFilterForm')]
  public function testValidateFilterForm(array $conditions, array $expected): void {
    $form_state = $this->filterFormState('node', array_map(static fn(array $condition): array => ['values' => []] + $condition, $conditions));
    $form_state->setValues(['label' => 'Test', 'id' => 'test', 'entity_type' => 'node', 'conditions' => $conditions, 'op' => 'Save']);

    $this->container->get('form_builder')->submitForm($this->filterForm('add'), $form_state);

    $this->assertSame($expected, array_map(strval(...), $form_state->getErrors()));
    $this->assertNull(TestmodeFilter::load('test'));
  }

  /**
   * Data provider for testValidateFilterForm().
   *
   * @return array<string, array<int, mixed>>
   *   Test cases.
   */
  public static function dataProviderValidateFilterForm(): array {
    return [
      'no conditions' => [[], ['conditions' => 'Add at least 1 condition. A filter with no conditions matches no items.']],
      'no field' => [[['field' => '', 'operator' => 'LIKE', 'values' => 'x']], ['conditions][0][field' => 'Choose a field.']],
      'missing field' => [[['field' => 'field_gone', 'operator' => 'LIKE', 'values' => 'x']], ['conditions][0][field' => 'Content has no field "field_gone".']],
      'no values' => [[['field' => 'title', 'operator' => 'LIKE', 'values' => " \n"]], ['conditions][0][values' => 'Enter at least 1 value.']],
      'operator of another kind of field' => [[['field' => 'title', 'operator' => 'NEWER', 'values' => '-1 hour']], ['conditions][0][operator' => 'The operator "NEWER" does not apply to Title.']],
      'not a number' => [[['field' => 'nid', 'operator' => '>', 'values' => 'abc']], ['conditions][0][values' => '"abc" is not a whole number.']],
    ];
  }

  /**
   * Tests that saving after an unapplied entity type change is rejected.
   */
  public function testValidateChangedEntityType(): void {
    $form_state = $this->filterFormState('node', [['field' => 'title', 'operator' => 'LIKE', 'values' => []]]);
    $form_state->setValues(['label' => 'Test', 'id' => 'test', 'entity_type' => 'user', 'conditions' => [0 => ['field' => 'title', 'operator' => 'LIKE', 'values' => 'x']], 'op' => 'Save']);

    $this->container->get('form_builder')->submitForm($this->filterForm('add'), $form_state);

    $this->assertSame(['entity_type' => 'Click <em>Update form</em> to load the fields of the new entity type before you save.'], array_map(strval(...), $form_state->getErrors()));
    $this->assertNull(TestmodeFilter::load('test'));
  }

  /**
   * Tests that a filter with a broken condition can be saved as disabled.
   */
  public function testDisableBrokenFilter(): void {
    $this->saveFilter('broken', 'node', [['field_gone', 'LIKE', ['x']]], ['label' => 'Broken']);

    $form_state = $this->filterFormState('node', [['field' => 'field_gone', 'operator' => 'LIKE', 'values' => ['x']]]);
    $form_state->setValues(['label' => 'Broken', 'status' => NULL, 'conditions' => [0 => ['field' => 'field_gone', 'operator' => 'LIKE', 'values' => 'x']], 'op' => 'Save']);

    $this->container->get('form_builder')->submitForm($this->filterForm('edit', 'broken'), $form_state);

    $this->assertSame([], $form_state->getErrors());
    $filter = TestmodeFilter::load('broken');
    $this->assertNotNull($filter);
    $this->assertFalse($filter->status());
    $this->assertSame('field_gone', $filter->getConditions()[0]['field'], 'The broken condition is kept for repair.');
  }

  /**
   * Tests the AJAX handlers that change the conditions.
   */
  public function testConditionHandlers(): void {
    $form_object = $this->filterForm('add');
    $form = [];

    $form_state = $this->filterFormState('node', [['field' => 'title', 'operator' => 'LIKE', 'values' => []]]);
    $form_state->setValues(['entity_type' => 'node', 'conditions' => [0 => ['field' => 'title', 'operator' => 'LIKE', 'values' => "[A%\n[B%"]]]);
    $form_state->setUserInput(['conditions' => ['stale'], 'label' => 'Kept']);

    $form_object->addConditionSubmit($form, $form_state);
    $this->assertSame([
      ['field' => 'title', 'operator' => 'LIKE', 'values' => ['[A%', '[B%']],
      ['field' => '', 'operator' => 'LIKE', 'values' => []],
    ], $form_state->get('conditions'), 'The submitted values are kept and an empty condition is added.');
    $this->assertTrue($form_state->isRebuilding());
    $this->assertSame(['label' => 'Kept'], $form_state->getUserInput(), 'The input of the conditions is cleared, other input stays.');

    $form_state->setValues(['entity_type' => 'node', 'conditions' => [0 => ['field' => 'title', 'operator' => 'LIKE', 'values' => '[A%'], 1 => ['field' => 'status', 'operator' => '=', 'values' => ['v:1' => 'v:1', 'v:0' => 0]]]]);
    $form_state->setTriggeringElement(['#condition_delta' => 0]);
    $form_object->removeConditionSubmit($form, $form_state);
    $this->assertSame([['field' => 'status', 'operator' => '=', 'values' => ['1']]], $form_state->get('conditions'), 'The clicked condition is removed and checked values lose their prefix.');

    $form_state->setValues(['entity_type' => 'node', 'conditions' => [0 => ['field' => 'uid', 'operator' => '=', 'values' => [['target_id' => 5], ['target_id' => 7]]]]]);
    $form_object->addConditionSubmit($form, $form_state);
    $this->assertSame(['5', '7'], $form_state->get('conditions')[0]['values'], 'Entity autocomplete values become target IDs.');

    $form_state->setValues(['entity_type' => 'node', 'conditions' => [0 => ['field' => 'type', 'operator' => '=', 'values' => '[A%']]]);
    $form_object->refreshSubmit($form, $form_state);
    $this->assertSame([['field' => 'type', 'operator' => '=', 'values' => []]], $form_state->get('conditions'), 'A changed field keeps only the values of its closed set.');

    $form_state->setValues(['entity_type' => 'node', 'conditions' => [0 => ['field' => 'created', 'operator' => 'LIKE', 'values' => 'x']]]);
    $form_object->refreshSubmit($form, $form_state);
    $this->assertSame('NEWER', $form_state->get('conditions')[0]['operator'], 'A field of another kind gets its first operator.');

    $form_state->setValues(['entity_type' => 'taxonomy_term', 'conditions' => []]);
    $form_object->refreshSubmit($form, $form_state);
    $this->assertSame('taxonomy_term', $form_state->get('entity_type'));
    $this->assertSame([['field' => 'name', 'operator' => 'LIKE', 'values' => []]], $form_state->get('conditions'), 'A new entity type starts with a condition on its label field.');
  }

  /**
   * Tests the preview of the matching items.
   */
  public function testPreview(): void {
    foreach (['[QA] One', 'Two', '[QA] Three'] as $title) {
      Node::create(['type' => 'page', 'title' => $title])->save();
    }

    $form_object = $this->filterForm('add');
    $form = [];

    $form_state = $this->filterFormState('node', []);
    $form_state->setValues(['entity_type' => 'node', 'conditions' => [0 => ['field' => 'title', 'operator' => 'LIKE', 'values' => '[QA%']]]);
    $form_object->previewSubmit($form, $form_state);
    $this->assertSame(['count' => 2, 'total' => 3, 'labels' => ['[QA] Three', '[QA] One']], $form_state->get('preview'));

    $form_state->setValues(['entity_type' => 'node', 'conditions' => [0 => ['field' => 'field_gone', 'operator' => 'LIKE', 'values' => 'x']]]);
    $form_object->previewSubmit($form, $form_state);
    $this->assertSame(['error' => 'Condition 1: Content has no field "field_gone".'], $form_state->get('preview'));

    $built = $this->container->get('form_builder')->buildForm($form_object, $form_state);
    $this->assertStringContainsString('field_gone', (string) $built['settings']['preview']['result']['error']['#markup']);
  }

  /**
   * Tests the field suggestions of the field picker.
   *
   * @param string $entity_type_id
   *   The entity type of the filter.
   * @param string $typed
   *   The typed text.
   * @param string|null $expected_path
   *   A path that the suggestions hold, or NULL for no suggestions.
   * @param string|null $expected_label
   *   The label of that path.
   */
  #[DataProvider('dataProviderFieldAutocomplete')]
  public function testFieldAutocomplete(string $entity_type_id, string $typed, ?string $expected_path, ?string $expected_label): void {
    $controller = $this->container->get('class_resolver')->getInstanceFromDefinition(FieldAutocompleteController::class);

    $suggestions = json_decode((string) $controller->handle(Request::create('/', 'GET', ['q' => $typed]), $entity_type_id)->getContent(), TRUE, 512, JSON_THROW_ON_ERROR);
    $this->assertIsArray($suggestions);
    $this->assertLessThanOrEqual(20, count($suggestions));

    if ($expected_path === NULL) {
      $this->assertSame([], $suggestions);

      return;
    }

    $labels = array_column($suggestions, 'label', 'value');
    $this->assertSame($expected_label, $labels[$expected_path] ?? NULL);
  }

  /**
   * Data provider for testFieldAutocomplete().
   *
   * @return array<string, array<int, string|null>>
   *   Test cases.
   */
  public static function dataProviderFieldAutocomplete(): array {
    return [
      'own field' => ['node', 'titl', 'title', 'Title (title)'],
      'field through a reference' => ['node', 'MAIL', 'uid.entity.mail', 'Authored by (uid) → User: Email (uid.entity.mail)'],
      'path' => ['node', 'entity.mail', 'uid.entity.mail', 'Authored by (uid) → User: Email (uid.entity.mail)'],
      'group of a reference' => ['node', '(uid) → user', 'uid.entity.mail', 'Authored by (uid) → User: Email (uid.entity.mail)'],
      'group of the own fields' => ['user', 'user:', NULL, NULL],
      'no match' => ['node', 'zzz', NULL, NULL],
      'entity type that cannot be filtered' => ['user_role', 'label', NULL, NULL],
    ];
  }

  /**
   * Tests that the duplicate form starts from a copy of the filter.
   */
  public function testDuplicate(): void {
    $original = TestmodeFilter::load('node_title');
    $this->assertNotNull($original);

    $form_object = $this->filterForm('duplicate');
    $route_match = new RouteMatch('entity.testmode_filter.duplicate_form', new Route('/filter/{testmode_filter}/duplicate'), ['testmode_filter' => $original], ['testmode_filter' => 'node_title']);
    $duplicate = $form_object->getEntityFromRouteMatch($route_match, 'testmode_filter');

    $this->assertInstanceOf(TestmodeFilter::class, $duplicate);
    $this->assertTrue($duplicate->isNew());
    $this->assertNull($duplicate->id());
    $this->assertSame('Test content (copy)', $duplicate->label());
    $this->assertSame($original->getConditions(), $duplicate->getConditions());

  }

  /**
   * Gets the filter form object for an operation.
   *
   * @param string $operation
   *   The operation: 'add', 'edit' or 'duplicate'.
   * @param string|null $id
   *   The ID of the filter to edit, NULL for a new filter.
   *
   * @return \Drupal\testmode\Form\TestmodeFilterForm
   *   The form object.
   */
  protected function filterForm(string $operation, ?string $id = NULL): TestmodeFilterForm {
    $form_object = $this->container->get('entity_type.manager')->getFormObject('testmode_filter', $operation);

    if (!$form_object instanceof TestmodeFilterForm) {
      throw new \UnexpectedValueException('The filter form is not a TestmodeFilterForm.');
    }

    $form_object->setEntity($id === NULL ? TestmodeFilter::create() : TestmodeFilter::load($id) ?? throw new \UnexpectedValueException('No filter ' . $id));

    return $form_object;
  }

  /**
   * Creates a form state with the stored entity type and conditions.
   *
   * @param string $entity_type_id
   *   The entity type ID.
   * @param list<array<string, mixed>> $conditions
   *   The stored conditions, which set the rows of the conditions table.
   *
   * @return \Drupal\Core\Form\FormState
   *   The form state.
   */
  protected function filterFormState(string $entity_type_id, array $conditions): FormState {
    $form_state = new FormState();
    $form_state->set('entity_type', $entity_type_id);
    $form_state->set('conditions', $conditions);

    return $form_state;
  }

}
