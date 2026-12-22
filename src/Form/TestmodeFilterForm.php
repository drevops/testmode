<?php

declare(strict_types=1);

namespace Drupal\testmode\Form;

use Drupal\Component\Utility\Html;
use Drupal\Core\Entity\ContentEntityTypeInterface;
use Drupal\Core\Entity\EntityForm;
use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Routing\RouteMatchInterface;
use Drupal\testmode\ConditionOperators;
use Drupal\testmode\Entity\TestmodeFilter;
use Drupal\testmode\FieldPathResolver;
use Drupal\testmode\FilterChecker;
use Drupal\testmode\FilterListings;
use Drupal\testmode\FilterQuery;
use Drupal\testmode\Testmode;
use Drupal\testmode\TestmodeFilterInterface;

/**
 * Adds, edits or duplicates a Testmode filter.
 *
 * The form keeps the entity type and the conditions in the form state, so the
 * AJAX buttons can add, remove and change conditions without saving.
 */
class TestmodeFilterForm extends EntityForm {

  /**
   * The form sections that the AJAX buttons read without validating the form.
   */
  protected const AJAX_SECTIONS = [['entity_type'], ['views'], ['views_other'], ['exclude'], ['terms_overview'], ['conditions']];

  /**
   * The ID of the wrapper of the settings that depend on the entity type.
   */
  protected const SETTINGS_WRAPPER = 'testmode-filter-settings';

  /**
   * The prefix of the checkbox keys of a value with a closed set.
   *
   * A checkbox whose key is '0' returns the same value checked or not, so the
   * keys carry a prefix.
   */
  protected const CHOICE_PREFIX = 'v:';

  public function __construct(
    protected FieldPathResolver $resolver,
    protected FilterListings $listings,
    protected FilterQuery $filterQuery,
    protected FilterChecker $checker,
  ) {
  }

  /**
   * {@inheritdoc}
   */
  public function getEntityFromRouteMatch(RouteMatchInterface $route_match, $entity_type_id): EntityInterface {
    $entity = parent::getEntityFromRouteMatch($route_match, $entity_type_id);

    if ($this->operation !== 'duplicate' || !$entity instanceof TestmodeFilterInterface) {
      return $entity;
    }

    $duplicate = $entity->createDuplicate();
    $duplicate->set('label', $entity->label() . ' ' . $this->t('(copy)'));

    return $duplicate;
  }

  /**
   * {@inheritdoc}
   */
  public function form(array $form, FormStateInterface $form_state): array {
    $form = parent::form($form, $form_state);
    $form['#attached']['library'][] = 'testmode/filter_form';
    $filter = $this->filter();

    if ($form_state->get('conditions') === NULL) {
      $form_state->set('entity_type', $filter->getTargetEntityTypeId());
      $form_state->set('conditions', $filter->getConditions());
    }

    $entity_type_id = (string) $form_state->get('entity_type');

    $form['help'] = [
      '#markup' => '<p>' . $this->t('A filter keeps the items of 1 entity type that match <strong>all</strong> of its conditions, in the listings it applies to. When other filters apply to the same listing, an item stays if it matches <strong>any</strong> of them.') . '</p>',
    ];

    $form['label'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Name'),
      '#required' => TRUE,
      '#maxlength' => 64,
      '#default_value' => $filter->label(),
    ];

    $form['id'] = [
      '#type' => 'machine_name',
      '#default_value' => $filter->isNew() ? '' : $filter->id(),
      '#machine_name' => [
        // A string callable, so the form cache can serialize it.
        'exists' => TestmodeFilter::class . '::load',
        'source' => ['label'],
      ],
      '#disabled' => !$filter->isNew(),
      '#description' => $this->t("Use lowercase letters, numbers and underscores. The filter is saved as <code>testmode.filter.&lt;name&gt;.yml</code>, and the name can't change after the first save."),
    ];

    $form['status'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Enabled'),
      '#default_value' => $filter->status(),
    ];

    $form['entity_type'] = $filter->isNew()
      ? [
        '#type' => 'select',
        '#title' => $this->t('Entity type'),
        '#description' => $this->t("The filter keeps or removes items of this type. You can't change the entity type after the first save."),
        '#options' => array_map(static fn(ContentEntityTypeInterface $entity_type): string => sprintf('%s (%s)', $entity_type->getLabel(), $entity_type->id()), $this->resolver->filterableEntityTypes()),
        '#empty_option' => $this->t('- Select -'),
        '#required' => TRUE,
        '#default_value' => $entity_type_id,
        '#ajax' => $this->ajax(),
      ]
      : [
        '#type' => 'item',
        '#title' => $this->t('Entity type'),
        '#markup' => $this->t('@label (@id)', ['@label' => $this->resolver->entityTypeLabel($entity_type_id), '@id' => $entity_type_id]),
      ];

    // The selects trigger this button, which rebuilds the form without
    // validating it. Without JavaScript, the button is visible.
    $form['refresh'] = $this->ajaxButton($this->t('Update form'), 'testmode_refresh', '::refreshSubmit') + [
      '#attributes' => ['class' => ['js-hide']],
    ];

    // A triggered button runs its own AJAX callback, so the listings summary
    // needs a button whose callback returns only the summary.
    $form['refresh_applies_now'] = $this->ajaxButton($this->t('Update listings'), 'testmode_applies_now', '::appliesNowSubmit', '::appliesNowCallback', 'testmode-applies-now') + [
      '#attributes' => ['class' => ['js-hide']],
    ];

    $form['settings'] = [
      '#type' => 'container',
      '#attributes' => ['id' => self::SETTINGS_WRAPPER],
    ];

    if ($entity_type_id === '') {
      $form['settings']['empty'] = [
        '#markup' => '<p>' . $this->t('Choose an entity type to list its views and fields.') . '</p>',
      ];

      return $form;
    }

    $form['settings']['applies_to'] = $this->buildAppliesTo($form_state, $filter, $entity_type_id);
    $form['settings']['conditions_fieldset'] = $this->buildConditions($form_state, $entity_type_id);
    $form['settings']['preview'] = $this->buildPreview($form_state, $entity_type_id);

    return $form;
  }

  /**
   * Builds the listings that the filter applies to.
   *
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   * @param \Drupal\testmode\TestmodeFilterInterface $filter
   *   The filter.
   * @param string $entity_type_id
   *   The entity type ID.
   *
   * @return array<string, mixed>
   *   The fieldset.
   */
  protected function buildAppliesTo(FormStateInterface $form_state, TestmodeFilterInterface $filter, string $entity_type_id): array {
    $entity_type_label = $this->resolver->entityTypeLabel($entity_type_id);
    $views = $this->listings->views($entity_type_id);
    $options = [];

    foreach ($views as $view_id => $view) {
      $options[$view_id] = $view['search_api']
        ? (string) $this->t('@label (@id), Search API', ['@label' => $view['label'], '@id' => $view_id])
        : (string) $this->t('@label (@id)', ['@label' => $view['label'], '@id' => $view_id]);
    }

    // A duplicate can switch to another entity type, whose views differ.
    $stored = $entity_type_id === $filter->getTargetEntityTypeId();
    $include = $stored ? $filter->getInclude() : [];
    $checked = array_values(array_intersect($include, array_keys($options)));
    $other = array_values(array_diff($include, $checked));
    $applies_now_ajax = [
      'callback' => '::appliesNowCallback',
      'wrapper' => 'testmode-applies-now',
      'trigger_as' => ['name' => 'testmode_applies_now'],
      'event' => 'change',
      'progress' => ['type' => 'none'],
    ];

    $element = [
      '#type' => 'fieldset',
      '#title' => $this->t('Applies to'),
    ];

    $element['views'] = [
      '#type' => 'checkboxes',
      '#title' => $this->t('Views of @label', ['@label' => $entity_type_label]),
      '#options' => $options,
      '#default_value' => $checked,
      '#access' => $options !== [],
      '#ajax' => $applies_now_ajax,
    ];

    $element['no_views'] = [
      '#markup' => '<p>' . $this->t('No view lists @label items. Enter view names below for views that a test module adds.', ['@label' => $entity_type_label]) . '</p>',
      '#access' => $options === [],
    ];

    $element['views_other'] = [
      '#type' => 'textarea',
      '#title' => $this->t('Other views or wildcards'),
      '#description' => $this->t('Enter view machine names, 1 per line. <code>*</code> matches any characters, so <code>*</code> alone matches every @label view and <code>media_*</code> matches every view whose name starts with <code>media_</code>.', ['@label' => $entity_type_label]),
      '#rows' => 2,
      '#default_value' => Testmode::arrayToMultiline($other),
      '#ajax' => $applies_now_ajax,
    ];

    $element['exclude'] = [
      '#type' => 'textarea',
      '#title' => $this->t('Exclude'),
      '#description' => $this->t("Enter views to leave out, 1 per line, with the same wildcards. A view listed here stays unfiltered, even when it's also checked or included above."),
      '#rows' => 2,
      '#default_value' => Testmode::arrayToMultiline($stored ? $filter->getExclude() : []),
      '#ajax' => $applies_now_ajax,
    ];

    $element['terms_overview'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Also filter the terms overview page'),
      '#description' => $this->t("The term list page of each vocabulary isn't a view, so the view options above don't cover it."),
      '#default_value' => $stored && $filter->includesTermsOverview(),
      '#access' => $entity_type_id === 'taxonomy_term',
      '#ajax' => $applies_now_ajax,
    ];

    $element['applies_now'] = $this->buildAppliesNow($form_state, $filter, $entity_type_id);

    return $element;
  }

  /**
   * Builds the summary of the listings that the filter applies to.
   *
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   * @param \Drupal\testmode\TestmodeFilterInterface $filter
   *   The filter.
   * @param string $entity_type_id
   *   The entity type ID.
   *
   * @return array<string, mixed>
   *   The render array.
   */
  protected function buildAppliesNow(FormStateInterface $form_state, TestmodeFilterInterface $filter, string $entity_type_id): array {
    $stored = $entity_type_id === $filter->getTargetEntityTypeId();
    $include = $form_state->hasValue('views') || $form_state->hasValue('views_other') ? $this->submittedInclude($form_state) : ($stored ? $filter->getInclude() : []);
    $exclude = $form_state->hasValue('exclude') ? Testmode::multilineToArray((string) $form_state->getValue('exclude')) : ($stored ? $filter->getExclude() : []);
    $terms_overview = $form_state->hasValue('terms_overview') ? (bool) $form_state->getValue('terms_overview') : $stored && $filter->includesTermsOverview();

    $listings = $this->listings->selectedViews($entity_type_id, $include, $exclude);
    if ($entity_type_id === 'taxonomy_term' && $terms_overview) {
      $listings[] = (string) $this->t('the terms overview page');
    }

    $build = [
      '#type' => 'container',
      '#attributes' => ['id' => 'testmode-applies-now'],
      'summary' => [
        '#markup' => '<p><strong>' . $this->t('Applies to these listings:') . '</strong> ' . ($listings === [] ? $this->t('none') : Html::escape(implode(', ', $listings))) . '</p>',
      ],
    ];

    $view_ids = array_keys($this->listings->views($entity_type_id));
    $unknown = array_filter(array_merge($include, $exclude), static fn(string $entry): bool => !str_contains($entry, '*') && !in_array($entry, $view_ids, TRUE));
    $unmatched = array_filter($include, static fn(string $entry): bool => str_contains($entry, '*') && array_filter($view_ids, static fn(string $view_id): bool => Testmode::matchWildcard($entry, $view_id)) === []);

    if ($unknown !== []) {
      $build['unknown'] = [
        '#markup' => '<p>' . $this->t('No @label view is named %views. Keep the entry if a test module adds that view. Until it exists, the drift check reports it.', ['@label' => $this->resolver->entityTypeLabel($entity_type_id), '%views' => implode(', ', $unknown)]) . '</p>',
      ];
    }

    if ($unmatched !== []) {
      $build['unmatched'] = [
        '#markup' => '<p>' . $this->t('The wildcard %wildcards matches no view yet.', ['%wildcards' => implode(', ', $unmatched)]) . '</p>',
      ];
    }

    return $build;
  }

  /**
   * Builds the table of conditions.
   *
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   * @param string $entity_type_id
   *   The entity type ID.
   *
   * @return array<string, mixed>
   *   The fieldset.
   */
  protected function buildConditions(FormStateInterface $form_state, string $entity_type_id): array {
    $element = [
      '#type' => 'fieldset',
      '#title' => $this->t('Conditions'),
    ];

    // A fieldset description renders below the table, after the conditions.
    $element['help'] = [
      '#markup' => '<p>' . $this->t('An item must match <strong>all</strong> of these conditions. The field list also has the fields of the entities that each reference field points to, grouped under that reference field. To match either of 2 values on 1 field, enter both values in 1 condition.') . '</p>',
    ];

    $element['conditions'] = [
      '#type' => 'table',
      '#tree' => TRUE,
      '#attributes' => ['class' => ['testmode-conditions']],
      '#header' => [$this->t('Field'), $this->t('Operator'), $this->t('Values'), ''],
      '#empty' => $this->t('There are no conditions. Add at least 1.'),
    ];

    $conditions = $form_state->get('conditions');

    foreach (is_array($conditions) ? array_values($conditions) : [] as $delta => $condition) {
      if ($delta > 0) {
        $element['conditions']['and_' . $delta] = [
          'label' => [
            '#markup' => '<strong>' . $this->t('AND') . '</strong>',
            '#wrapper_attributes' => ['colspan' => 4],
          ],
        ];
      }

      $kind = $this->resolver->kind($entity_type_id, $condition['field']);

      $element['conditions'][$delta] = [
        'field' => [
          '#type' => 'textfield',
          '#title' => $this->t('Field'),
          '#title_display' => 'invisible',
          '#default_value' => $condition['field'],
          '#placeholder' => $this->t('Type a field name'),
          '#size' => 30,
          '#autocomplete_route_name' => 'testmode.field_autocomplete',
          '#autocomplete_route_parameters' => ['entity_type_id' => $entity_type_id],
          '#description' => $this->fieldDescription($entity_type_id, $condition['field']),
          // A blur event would also fire while a suggestion is being picked.
          '#ajax' => $this->ajax() + ['event' => 'change'],
        ],
        'operator' => [
          '#type' => 'select',
          '#title' => $this->t('Operator'),
          '#title_display' => 'invisible',
          '#options' => $this->operatorOptions($kind, $condition['operator']),
          '#default_value' => $condition['operator'],
          '#description' => $this->operatorDescription($condition['operator']),
          '#ajax' => $this->ajax(),
        ],
        'values' => $this->buildValues($entity_type_id, $condition),
        'remove' => $this->ajaxButton($this->t('Remove'), 'testmode_remove_' . $delta, '::removeConditionSubmit') + [
          '#condition_delta' => $delta,
        ],
      ];
    }

    $element['add'] = $this->ajaxButton($this->t('Add condition'), 'testmode_add_condition', '::addConditionSubmit');

    return $element;
  }

  /**
   * Builds the values widget of a condition.
   *
   * @param string $entity_type_id
   *   The entity type ID.
   * @param array{field: string, operator: string, values: list<string>} $condition
   *   The condition.
   *
   * @return array<string, mixed>
   *   Checkboxes for a non-empty closed set of values with the '=' and '!='
   *   operators, a textarea otherwise.
   */
  protected function buildValues(string $entity_type_id, array $condition): array {
    $operator = $condition['operator'];

    if (ConditionOperators::valueCount($operator) === 0) {
      return ['#markup' => $this->t('No values needed.')];
    }

    $exact = in_array($operator, ['=', '!='], TRUE);
    $choices = $exact && $condition['field'] !== '' ? $this->resolver->choices($entity_type_id, $condition['field']) : NULL;

    // An entity type without bundles has an empty set, which needs free text.
    if ($choices !== NULL && $choices !== []) {
      $options = [];
      foreach ($choices as $value => $label) {
        $options[self::CHOICE_PREFIX . $value] = (string) $this->t('@label (@value)', ['@label' => $label, '@value' => $value]);
      }

      // A stored value outside the set, such as a deleted bundle, stays
      // selectable, so saving the form keeps it.
      foreach (array_diff($condition['values'], array_map(strval(...), array_keys($choices))) as $value) {
        $options[self::CHOICE_PREFIX . $value] = (string) $this->t('@value (missing)', ['@value' => $value]);
      }

      return [
        '#type' => 'checkboxes',
        '#title' => $this->t('Values'),
        '#title_display' => 'invisible',
        '#options' => $options,
        '#default_value' => array_map(static fn(string $value): string => self::CHOICE_PREFIX . $value, $condition['values']),
      ];
    }

    $reference_values = $this->buildReferenceValues($entity_type_id, $condition);
    if ($reference_values !== NULL) {
      return $reference_values;
    }

    if (ConditionOperators::valueCount($operator) === 1) {
      return [
        '#type' => 'textfield',
        '#title' => $this->t('Value'),
        '#title_display' => 'invisible',
        '#default_value' => $condition['values'][0] ?? '',
        '#description' => in_array($operator, ConditionOperators::RELATIVE_TIME, TRUE)
          ? $this->t('Enter a date, such as <code>2026-01-31</code>, or a time relative to now, such as <code>-1 hour</code> or <code>-2 days</code>.')
          : $this->t('Enter 1 number.'),
      ];
    }

    $description = match (TRUE) {
      $operator === 'BETWEEN' => $this->t('Enter the minimum on the first line and the maximum on the second. Both are included.'),
      in_array($operator, ['LIKE', 'NOT LIKE'], TRUE) => $this->t('Enter 1 pattern per line. <code>%</code> matches any number of characters and <code>_</code> matches exactly 1.'),
      isset(ConditionOperators::LIKE_FORMATS[ConditionOperators::positive($operator)]) => $this->t('Enter 1 text per line. <code>%</code> and <code>_</code> match themselves.'),
      default => $this->t('Enter 1 value per line.'),
    };

    return [
      '#type' => 'textarea',
      '#title' => $this->t('Values'),
      '#title_display' => 'invisible',
      '#rows' => 2,
      '#default_value' => Testmode::arrayToMultiline($condition['values']),
      '#description' => $description,
    ];
  }

  /**
   * Builds the autocomplete of the values of a reference field.
   *
   * @param string $entity_type_id
   *   The entity type ID.
   * @param array{field: string, operator: string, values: list<string>} $condition
   *   The condition.
   *
   * @return array<string, mixed>|null
   *   An entity autocomplete for the '=' and '!=' operators on the target ID
   *   of a reference to content. NULL otherwise, and when a stored ID has no
   *   entity, which the autocomplete would drop.
   */
  protected function buildReferenceValues(string $entity_type_id, array $condition): ?array {
    if (!in_array($condition['operator'], ['=', '!='], TRUE) || $condition['field'] === '') {
      return NULL;
    }

    $target_type_id = $this->resolver->referenceTargetType($entity_type_id, $condition['field']);

    if ($target_type_id === NULL) {
      return NULL;
    }

    $entities = $condition['values'] === [] ? [] : $this->entityTypeManager->getStorage($target_type_id)->loadMultiple($condition['values']);

    if (count($entities) !== count($condition['values'])) {
      return NULL;
    }

    return [
      '#type' => 'entity_autocomplete',
      '#title' => $this->t('Values'),
      '#title_display' => 'invisible',
      '#target_type' => $target_type_id,
      '#tags' => TRUE,
      '#maxlength' => 1024,
      '#default_value' => array_values(array_filter(array_map(static fn(string $id) => $entities[$id] ?? NULL, $condition['values']))),
      '#description' => $this->t('Start typing a name. Separate several with commas.'),
    ];
  }

  /**
   * Describes the field path of a condition.
   *
   * @param string $entity_type_id
   *   The entity type ID.
   * @param string $path
   *   The field path.
   *
   * @return string
   *   The label of the field, or the reason the path does not resolve. Empty
   *   for an empty path.
   */
  protected function fieldDescription(string $entity_type_id, string $path): string {
    if ($path === '') {
      return '';
    }

    try {
      $this->resolver->resolve($entity_type_id, $path);
    }
    catch (\InvalidArgumentException $exception) {
      return $exception->getMessage();
    }

    return $this->resolver->label($entity_type_id, $path);
  }

  /**
   * Builds the preview of the matching items.
   *
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   * @param string $entity_type_id
   *   The entity type ID.
   *
   * @return array<string, mixed>
   *   The fieldset.
   */
  protected function buildPreview(FormStateInterface $form_state, string $entity_type_id): array {
    $element = [
      '#type' => 'fieldset',
      '#title' => $this->t('Preview'),
    ];

    $element['button'] = $this->ajaxButton($this->t('Preview matches'), 'testmode_preview', '::previewSubmit', '::previewCallback', 'testmode-filter-preview');

    $element['result'] = [
      '#type' => 'container',
      '#attributes' => ['id' => 'testmode-filter-preview'],
    ];

    $preview = $form_state->get('preview');
    if (!is_array($preview)) {
      return $element;
    }

    $entity_type_label = $this->resolver->entityTypeLabel($entity_type_id);

    if (isset($preview['error'])) {
      $element['result']['error'] = [
        '#markup' => '<p>' . $this->t('Fix these conditions to preview the matches: @errors', ['@errors' => $preview['error']]) . '</p>',
      ];

      return $element;
    }

    $element['result']['count'] = [
      '#markup' => '<p>' . $this->formatPlural((int) $preview['count'], 'Matches 1 of @total @label items.', 'Matches @count of @total @label items.', ['@total' => $preview['total'], '@label' => $entity_type_label]) . '</p>',
    ];

    $element['result']['labels'] = [
      '#theme' => 'item_list',
      '#list_type' => 'ol',
      '#items' => $preview['labels'],
      '#access' => $preview['labels'] !== [],
    ];

    $element['result']['note'] = [
      '#markup' => '<p>' . $this->t('The list shows up to 10 matches, newest first. The preview checks every @label item, whichever listings the filter applies to.', ['@label' => mb_strtolower($entity_type_label)]) . '</p>',
    ];

    return $element;
  }

  /**
   * {@inheritdoc}
   */
  public function validateForm(array &$form, FormStateInterface $form_state): void {
    parent::validateForm($form, $form_state);

    $this->syncConditions($form_state);
    $entity_type_id = $this->submittedEntityTypeId($form_state);

    if ($entity_type_id === '') {
      return;
    }

    // Without JavaScript, the conditions on the page still belong to the
    // entity type that the form loaded with.
    if ($entity_type_id !== (string) $form_state->get('entity_type')) {
      $form_state->setErrorByName('entity_type', $this->t('Click <em>Update form</em> to load the fields of the new entity type before you save.'));

      return;
    }

    // A disabled filter applies nowhere, so a broken one can be switched off
    // and kept for repair.
    if (!(bool) $form_state->getValue('status')) {
      return;
    }

    $conditions = (array) $form_state->get('conditions');

    if ($conditions === []) {
      $form_state->setErrorByName('conditions', $this->t('Add at least 1 condition. A filter with no conditions matches no items.'));
    }

    foreach ($conditions as $delta => $condition) {
      $errors = $condition['field'] === '' ? ['field' => (string) $this->t('Choose a field.')] : $this->checker->conditionErrors($entity_type_id, $condition);

      if ($condition['values'] === [] && ConditionOperators::valueCount($condition['operator']) !== 0) {
        $errors += ['values' => (string) $this->t('Enter at least 1 value.')];
      }

      foreach ($errors as $element => $message) {
        $form_state->setErrorByName('conditions][' . $delta . '][' . $element, $message);
      }
    }
  }

  /**
   * Accepts a submission of an AJAX button without validating the form.
   *
   * @param array<string, mixed> $form
   *   The form.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   */
  public function ajaxValidate(array &$form, FormStateInterface $form_state): void {
  }

  /**
   * Rebuilds the form after the entity type, a field or an operator changes.
   *
   * @param array<string, mixed> $form
   *   The form.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   */
  public function refreshSubmit(array &$form, FormStateInterface $form_state): void {
    $entity_type_id = $this->submittedEntityTypeId($form_state);

    if ($entity_type_id !== (string) $form_state->get('entity_type')) {
      $form_state->set('entity_type', $entity_type_id);
      $form_state->set('conditions', $this->defaultConditions($entity_type_id));
      $this->clearInput($form_state, ['views', 'views_other', 'exclude', 'terms_overview']);

      foreach (['views', 'views_other', 'exclude', 'terms_overview'] as $key) {
        $form_state->unsetValue($key);
      }
    }
    else {
      $before = $this->storedConditions($form_state);
      $this->syncConditions($form_state);
      $form_state->set('conditions', $this->dropStaleChoices($entity_type_id, $before, $this->storedConditions($form_state)));
    }

    $form_state->set('preview', NULL);
    $this->clearInput($form_state, ['conditions']);
    $form_state->setRebuild();
  }

  /**
   * Adds an empty condition.
   *
   * @param array<string, mixed> $form
   *   The form.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   */
  public function addConditionSubmit(array &$form, FormStateInterface $form_state): void {
    $this->syncConditions($form_state);

    $conditions = (array) $form_state->get('conditions');
    $conditions[] = ['field' => '', 'operator' => 'LIKE', 'values' => []];
    $form_state->set('conditions', $conditions);
    $form_state->set('preview', NULL);

    $this->clearInput($form_state, ['conditions']);
    $form_state->setRebuild();
  }

  /**
   * Removes the condition of the clicked button.
   *
   * @param array<string, mixed> $form
   *   The form.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   */
  public function removeConditionSubmit(array &$form, FormStateInterface $form_state): void {
    $this->syncConditions($form_state);

    $conditions = (array) $form_state->get('conditions');
    unset($conditions[(int) ($form_state->getTriggeringElement()['#condition_delta'] ?? -1)]);
    $form_state->set('conditions', array_values($conditions));
    $form_state->set('preview', NULL);

    $this->clearInput($form_state, ['conditions']);
    $form_state->setRebuild();
  }

  /**
   * Counts the items that match the conditions.
   *
   * @param array<string, mixed> $form
   *   The form.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   */
  public function previewSubmit(array &$form, FormStateInterface $form_state): void {
    $this->syncConditions($form_state);

    $filter = $this->entityTypeManager->getStorage('testmode_filter')->create([
      'id' => 'testmode_preview',
      'label' => 'Preview',
      'entity_type' => (string) $form_state->get('entity_type'),
    ]);

    if ($filter instanceof TestmodeFilterInterface) {
      $filter->setConditions((array) $form_state->get('conditions'));

      try {
        $form_state->set('preview', $this->filterQuery->preview($filter));
      }
      catch (\InvalidArgumentException $exception) {
        $form_state->set('preview', ['error' => $exception->getMessage()]);
      }
    }

    $form_state->setRebuild();
  }

  /**
   * Rebuilds the summary of the listings that the filter applies to.
   *
   * @param array<string, mixed> $form
   *   The form.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   */
  public function appliesNowSubmit(array &$form, FormStateInterface $form_state): void {
    $this->syncConditions($form_state);
    $form_state->setRebuild();
  }

  /**
   * Returns the settings that depend on the entity type.
   *
   * @param array<string, mixed> $form
   *   The form.
   *
   * @return array<string, mixed>
   *   The settings wrapper.
   */
  public function ajaxCallback(array &$form): array {
    return $form['settings'];
  }

  /**
   * Returns the summary of the listings that the filter applies to.
   *
   * @param array<string, mixed> $form
   *   The form.
   *
   * @return array<string, mixed>
   *   The summary.
   */
  public function appliesNowCallback(array &$form): array {
    return $form['settings']['applies_to']['applies_now'] ?? [];
  }

  /**
   * Returns the preview of the matching items.
   *
   * @param array<string, mixed> $form
   *   The form.
   *
   * @return array<string, mixed>
   *   The preview.
   */
  public function previewCallback(array &$form): array {
    return $form['settings']['preview']['result'] ?? [];
  }

  /**
   * {@inheritdoc}
   */
  protected function copyFormValuesToEntity(EntityInterface $entity, array $form, FormStateInterface $form_state): void {
    if (!$entity instanceof TestmodeFilterInterface) {
      return;
    }

    if ($form_state->hasValue('label')) {
      $entity->set('label', trim((string) $form_state->getValue('label')));
    }

    if ($entity->isNew()) {
      if ($form_state->hasValue('id')) {
        $entity->set('id', (string) $form_state->getValue('id'));
      }

      $entity->setTargetEntityTypeId((string) $form_state->get('entity_type'));
    }

    if ($form_state->hasValue('status')) {
      $entity->setStatus((bool) $form_state->getValue('status'));
    }

    $entity->setInclude($this->submittedInclude($form_state));
    $entity->setExclude((string) $form_state->getValue('exclude'));
    $entity->setTermsOverview($entity->getTargetEntityTypeId() === 'taxonomy_term' && (bool) $form_state->getValue('terms_overview'));
    $entity->setConditions((array) $form_state->get('conditions'));
  }

  /**
   * {@inheritdoc}
   */
  public function save(array $form, FormStateInterface $form_state): int {
    $filter = $this->filter();
    $status = parent::save($form, $form_state);

    $this->messenger()->addStatus($this->t('Saved the %label filter.', ['%label' => $filter->label()]));

    $problems = $this->checker->problems($filter);
    if ($problems !== []) {
      $this->messenger()->addWarning($this->t('The drift check reports these problems in %label: @problems', [
        '%label' => $filter->label(),
        '@problems' => implode(' ', array_column($problems, 'message')),
      ]));
    }

    $form_state->setRedirect('testmode.admin_settings');

    return $status;
  }

  /**
   * Gets the filter that the form edits.
   *
   * @return \Drupal\testmode\TestmodeFilterInterface
   *   The filter.
   */
  protected function filter(): TestmodeFilterInterface {
    if (!$this->entity instanceof TestmodeFilterInterface) {
      throw new \UnexpectedValueException('The form edits an entity that is not a Testmode filter.');
    }

    return $this->entity;
  }

  /**
   * Gets the AJAX settings of an element that rebuilds the form.
   *
   * @param string $callback
   *   The callback that returns the part of the form to replace.
   * @param string $wrapper
   *   The ID of the element to replace.
   *
   * @return array<string, mixed>
   *   The settings, which submit the form through the refresh button.
   */
  protected function ajax(string $callback = '::ajaxCallback', string $wrapper = self::SETTINGS_WRAPPER): array {
    return [
      'callback' => $callback,
      'wrapper' => $wrapper,
      'trigger_as' => ['name' => 'testmode_refresh'],
    ];
  }

  /**
   * Builds a button that changes the form without validating it.
   *
   * @param \Drupal\Core\StringTranslation\TranslatableMarkup|string $label
   *   The button label.
   * @param string $name
   *   The button name, unique in the form.
   * @param string $submit
   *   The submit handler.
   * @param string $callback
   *   The AJAX callback.
   * @param string $wrapper
   *   The ID of the element that the callback replaces.
   *
   * @return array<string, mixed>
   *   The button.
   */
  protected function ajaxButton($label, string $name, string $submit, string $callback = '::ajaxCallback', string $wrapper = self::SETTINGS_WRAPPER): array {
    return [
      '#type' => 'submit',
      '#value' => $label,
      '#name' => $name,
      '#submit' => [$submit],
      '#validate' => ['::ajaxValidate'],
      '#limit_validation_errors' => self::AJAX_SECTIONS,
      '#ajax' => [
        'callback' => $callback,
        'wrapper' => $wrapper,
      ],
    ];
  }

  /**
   * Gets the operator options of a kind of field.
   *
   * @param string|null $kind
   *   The kind of the field, or NULL for a field that does not resolve.
   * @param string $current
   *   The stored operator, which stays selectable so validation can report it.
   *
   * @return array<string, string>
   *   Operator labels keyed by operator.
   */
  protected function operatorOptions(?string $kind, string $current): array {
    $labels = ConditionOperators::labels();
    $operators = ConditionOperators::forKind($kind);

    if (!in_array($current, $operators, TRUE) && isset($labels[$current])) {
      $operators[] = $current;
    }

    $options = [];
    foreach ($operators as $operator) {
      $options[$operator] = (string) $labels[$operator];
    }

    return $options;
  }

  /**
   * Describes when an operator holds.
   *
   * @param string $operator
   *   The operator.
   *
   * @return \Drupal\Core\StringTranslation\TranslatableMarkup
   *   The description.
   */
  protected function operatorDescription(string $operator) {
    return match (TRUE) {
      ConditionOperators::valueCount($operator) === 0 => $operator === 'EMPTY' ? $this->t('True when the field has no value.') : $this->t('True when the field has a value.'),
      ConditionOperators::isNegative($operator) => $this->t('True when <strong>none</strong> of the values match, or when the field is empty.'),
      ConditionOperators::valueCount($operator) !== NULL => $this->t('True when <strong>any</strong> value of the field satisfies it.'),
      default => $this->t('True when <strong>any</strong> of the values matches.'),
    };
  }

  /**
   * Gets the conditions that a new filter of an entity type starts with.
   *
   * @param string $entity_type_id
   *   The entity type ID.
   *
   * @return list<array{field: string, operator: string, values: list<string>}>
   *   A LIKE condition on the label field, or no condition when the entity
   *   type has no label field that a condition can match.
   */
  protected function defaultConditions(string $entity_type_id): array {
    $entity_type = $this->entityTypeManager->getDefinition($entity_type_id, FALSE);
    $label_key = $entity_type?->getKey('label');

    if (!is_string($label_key) || $label_key === '') {
      return [];
    }

    try {
      $this->resolver->resolve($entity_type_id, $label_key);
    }
    catch (\InvalidArgumentException) {
      return [];
    }

    return [['field' => $label_key, 'operator' => 'LIKE', 'values' => []]];
  }

  /**
   * Gets the conditions in the form state storage.
   *
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   *
   * @return list<array{field: string, operator: string, values: list<string>}>
   *   The conditions.
   */
  protected function storedConditions(FormStateInterface $form_state): array {
    $conditions = [];

    foreach ((array) $form_state->get('conditions') as $condition) {
      if (!is_array($condition)) {
        continue;
      }

      $conditions[] = [
        'field' => (string) ($condition['field'] ?? ''),
        'operator' => (string) ($condition['operator'] ?? 'LIKE'),
        'values' => array_values(array_map(strval(...), (array) ($condition['values'] ?? []))),
      ];
    }

    return $conditions;
  }

  /**
   * Drops the values that a changed condition can no longer hold.
   *
   * @param string $entity_type_id
   *   The entity type ID.
   * @param list<array{field: string, operator: string, values: list<string>}> $before
   *   The conditions before the submission.
   * @param list<array{field: string, operator: string, values: list<string>}> $after
   *   The submitted conditions.
   *
   * @return list<array{field: string, operator: string, values: list<string>}>
   *   The submitted conditions. A condition whose operator does not apply to
   *   its field gets the first operator that does. An operator without
   *   values drops them. A condition whose field changed, or whose operator
   *   changed to an exact match, keeps only the values of its closed set.
   */
  protected function dropStaleChoices(string $entity_type_id, array $before, array $after): array {
    foreach ($after as $delta => $condition) {
      $previous = $before[$delta] ?? NULL;
      $allowed = ConditionOperators::forKind($this->resolver->kind($entity_type_id, $condition['field']));

      // A field of another kind offers other operators.
      if ($condition['field'] !== '' && !in_array($condition['operator'], $allowed, TRUE)) {
        $condition['operator'] = $allowed[0];
        $after[$delta]['operator'] = $allowed[0];
      }

      if (ConditionOperators::valueCount($condition['operator']) === 0) {
        $after[$delta]['values'] = [];

        continue;
      }

      $exact = in_array($condition['operator'], ['=', '!='], TRUE);

      if ($previous === NULL || !$exact || ($previous['field'] === $condition['field'] && in_array($previous['operator'], ['=', '!='], TRUE))) {
        continue;
      }

      $choices = $this->resolver->choices($entity_type_id, $condition['field']);
      if ($choices !== NULL && $choices !== []) {
        $after[$delta]['values'] = array_values(array_intersect($condition['values'], array_map(strval(...), array_keys($choices))));
      }
    }

    return $after;
  }

  /**
   * Copies the submitted conditions into the form state storage.
   *
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   */
  protected function syncConditions(FormStateInterface $form_state): void {
    $submitted = $form_state->getValue('conditions');

    if (!is_array($submitted)) {
      return;
    }

    $conditions = [];
    foreach ($submitted as $delta => $row) {
      if (!is_int($delta) || !is_array($row)) {
        continue;
      }

      $values = $row['values'] ?? [];
      if (is_array($values) && is_array(reset($values))) {
        // Entity autocomplete values hold the target IDs.
        $values = array_values(array_filter(array_map(static fn(mixed $item): string => is_array($item) ? (string) ($item['target_id'] ?? '') : '', $values), static fn(string $value): bool => $value !== ''));
      }
      elseif (is_array($values)) {
        $checked = array_filter(array_map(strval(...), $values), static fn(string $value): bool => str_starts_with($value, self::CHOICE_PREFIX));
        $values = array_values(array_map(static fn(string $value): string => substr($value, strlen(self::CHOICE_PREFIX)), $checked));
      }
      else {
        $values = Testmode::multilineToArray((string) $values);
      }

      $conditions[] = [
        'field' => (string) ($row['field'] ?? ''),
        'operator' => in_array($row['operator'] ?? NULL, TestmodeFilterInterface::OPERATORS, TRUE) ? (string) $row['operator'] : 'LIKE',
        'values' => ($row['operator'] ?? NULL) === 'BETWEEN' ? array_values($values) : array_values(array_unique($values)),
      ];
    }

    $form_state->set('conditions', $conditions);
  }

  /**
   * Gets the entity type of the filter from the submission.
   *
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   *
   * @return string
   *   The selected entity type of a new filter, or the stored one.
   */
  protected function submittedEntityTypeId(FormStateInterface $form_state): string {
    return $this->filter()->isNew() && $form_state->hasValue('entity_type') ? (string) $form_state->getValue('entity_type') : (string) $form_state->get('entity_type');
  }

  /**
   * Gets the include list from the checked views and the free text.
   *
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   *
   * @return string[]
   *   The checked views, then the lines of the free text, without duplicates.
   */
  protected function submittedInclude(FormStateInterface $form_state): array {
    $checked = $form_state->getValue('views');
    $checked = is_array($checked) ? array_values(array_filter(array_map(strval(...), $checked), static fn(string $value): bool => $value !== '' && $value !== '0')) : [];

    return array_values(array_unique(array_merge($checked, Testmode::multilineToArray((string) $form_state->getValue('views_other')))));
  }

  /**
   * Removes submitted input, so the rebuilt elements show the stored values.
   *
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   * @param string[] $keys
   *   The top-level input keys.
   */
  protected function clearInput(FormStateInterface $form_state, array $keys): void {
    $input = $form_state->getUserInput();

    foreach ($keys as $key) {
      unset($input[$key]);
    }

    $form_state->setUserInput($input);
  }

}
