<?php

declare(strict_types=1);

namespace Drupal\testmode\Form;

use Drupal\Component\Render\FormattableMarkup;
use Drupal\Core\Entity\EntityForm;
use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Link;
use Drupal\Core\Routing\RouteMatchInterface;
use Drupal\Core\Url;
use Drupal\search_api\IndexInterface;
use Drupal\testmode\PatternFilter;
use Drupal\testmode\Testmode;
use Drupal\testmode\TestmodeFilterInterface;
use Drupal\views\Views;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Adds or edits a Testmode filter.
 */
class TestmodeFilterForm extends EntityForm {

  public function __construct(
    protected Testmode $testmode,
    protected PatternFilter $patternFilter,
  ) {
  }

  /**
   * {@inheritdoc}
   */
  public function getEntityFromRouteMatch(RouteMatchInterface $route_match, $entity_type_id): EntityInterface {
    $target = $route_match->getRawParameter('entity_type_id');

    if (!is_string($target)) {
      return parent::getEntityFromRouteMatch($route_match, $entity_type_id);
    }

    // The add form exists only for entity types that can have a filter and
    // have none yet.
    if (!isset($this->patternFilter->filterableEntityTypes()[$target]) || $this->testmode->getFilter($target) instanceof TestmodeFilterInterface) {
      throw new NotFoundHttpException();
    }

    return $this->testmode->getOrCreateFilter($target);
  }

  /**
   * {@inheritdoc}
   */
  public function form(array $form, FormStateInterface $form_state): array {
    $form = parent::form($form, $form_state);
    $filter = $this->filter();
    $entity_type_id = (string) $filter->id();
    $entity_type = $this->entityTypeManager->getDefinition($entity_type_id, FALSE);

    $form['entity_type'] = [
      '#type' => 'item',
      '#title' => $this->t('Entity type'),
      '#markup' => $this->t('@label (@id)', ['@label' => $filter->label(), '@id' => $entity_type_id]),
    ];

    $view_options = $this->viewOptions($entity_type_id);
    [$checked_views, $other_views] = $this->splitByOptions($filter->getViews(), $view_options);

    $form['views'] = [
      '#type' => 'checkboxes',
      '#title' => $this->t('Views'),
      '#description' => $this->t('The views of this entity type that the filter applies to, including views on a Search API index that holds it.'),
      '#options' => $view_options,
      '#default_value' => $checked_views,
      '#access' => $view_options !== [],
    ];

    $form['views_other'] = [
      '#type' => 'textarea',
      '#title' => $view_options === [] ? $this->t('Views') : $this->t('Other views or wildcards'),
      '#description' => $this->t('Machine names of views, 1 per line. Use <code>*</code> to match any characters, as in <code>media_*</code>. A view that does not exist yet, such as one that a test module installs, can be entered here.'),
      '#rows' => 3,
      '#default_value' => Testmode::arrayToMultiline($other_views),
    ];

    $like_doc_link = Link::fromTextAndUrl($this->t('MySQL LIKE'), Url::fromUri('https://dev.mysql.com/doc/refman/8.0/en/string-comparison-functions.html#operator_like'))->toString();

    $like_doc = '<ul>';
    $like_doc .= '<li><code>%</code> matches any number of characters, even zero characters.</li>';
    $like_doc .= '<li><code>_</code> matches exactly one character.</li>';
    $like_doc .= '<li><code>\%</code> matches one <code>%</code> character.</li>';
    $like_doc .= '<li><code>\_</code> matches one <code>_</code> character.</li>';
    $like_doc .= '</ul>';

    $form['patterns'] = [
      '#type' => 'textarea',
      '#title' => $this->t('Patterns'),
      '#description' => $this->t('Patterns that test content matches, 1 per line, in @like_doc_link syntax: @like_doc In a listed view, items whose fields match no pattern are filtered out.', [
        '@like_doc_link' => $like_doc_link,
        '@like_doc' => new FormattableMarkup($like_doc, []),
      ]),
      '#rows' => 3,
      '#required' => TRUE,
      '#default_value' => Testmode::arrayToMultiline($filter->getPatterns()),
    ];

    $field_options = $this->fieldOptions($entity_type_id);
    [$checked_fields, $other_fields] = $this->splitByOptions($filter->getFields(), $field_options);
    $label_field = $entity_type?->hasKey('label') ? (string) $entity_type->getKey('label') : NULL;

    $form['fields'] = [
      '#type' => 'checkboxes',
      '#title' => $this->t('Fields'),
      '#description' => $label_field === NULL
        ? $this->t('The fields that the patterns match. An item matches when any of these fields matches any pattern. The entity type has no label field, so select or enter at least 1 field.')
        : $this->t('The fields that the patterns match. An item matches when any of these fields matches any pattern. Leave the fields empty to match the %field label field.', ['%field' => $label_field]),
      '#options' => $field_options,
      '#default_value' => $checked_fields,
      '#access' => $field_options !== [],
    ];

    $form['fields_other'] = [
      '#type' => 'textarea',
      '#title' => $field_options === [] ? $this->t('Fields') : $this->t('Other fields or wildcards'),
      '#description' => $this->t('Field machine names, 1 per line. Use <code>*</code> to match any characters, as in <code>field_test_*</code>. Only base fields that hold 1 text value in the table of the entity data can be matched.'),
      '#rows' => 2,
      '#default_value' => Testmode::arrayToMultiline($other_fields),
    ];

    $form['settings'] = $this->buildSettings($filter);

    return $form;
  }

  /**
   * Builds the options that only the entity type of a filter has.
   *
   * @param \Drupal\testmode\TestmodeFilterInterface $filter
   *   The filter.
   *
   * @return array<string, mixed>
   *   The form element. Empty when the entity type has no options.
   */
  protected function buildSettings(TestmodeFilterInterface $filter): array {
    $settings = match ($filter->id()) {
      'taxonomy_term' => [
        'overview' => [
          '#type' => 'checkbox',
          '#title' => $this->t('Include the terms overview page'),
          '#description' => $this->t('The core terms overview page of a vocabulary does not use Views. Check this to filter it with the patterns too.'),
          '#default_value' => (bool) $filter->getSetting('overview', FALSE),
        ],
      ],
      default => [],
    };

    if ($settings === []) {
      return [];
    }

    return [
      '#type' => 'details',
      '#title' => $this->t('@label options', ['@label' => $filter->label()]),
      '#open' => TRUE,
      '#tree' => TRUE,
    ] + $settings;
  }

  /**
   * {@inheritdoc}
   */
  public function validateForm(array &$form, FormStateInterface $form_state): void {
    parent::validateForm($form, $form_state);

    $entity_type_id = (string) $this->filter()->id();
    $fields = $this->submittedList($form_state, 'fields');

    try {
      $this->patternFilter->resolveFields($entity_type_id, $fields);
    }
    catch (\InvalidArgumentException $exception) {
      // The checkboxes offer only fields that can be matched, so the cause is
      // in the free text or in an empty selection.
      $form_state->setErrorByName('fields_other', $exception->getMessage());
    }
  }

  /**
   * {@inheritdoc}
   */
  protected function copyFormValuesToEntity(EntityInterface $entity, array $form, FormStateInterface $form_state): void {
    if (!$entity instanceof TestmodeFilterInterface) {
      return;
    }

    $entity->setViews($this->submittedList($form_state, 'views'));
    $entity->setPatterns((string) $form_state->getValue('patterns'));
    $entity->setFields($this->submittedList($form_state, 'fields'));

    $settings = $form_state->getValue('settings');
    foreach (is_array($settings) ? $settings : [] as $key => $value) {
      $entity->setSetting((string) $key, (bool) $value);
    }
  }

  /**
   * {@inheritdoc}
   */
  public function save(array $form, FormStateInterface $form_state): int {
    $filter = $this->filter();
    $status = parent::save($form, $form_state);

    $this->messenger()->addStatus($this->t('Saved the %label filter.', ['%label' => $filter->label()]));

    $view_ids = $this->moduleHandler->moduleExists('views') ? array_keys($this->entityTypeManager->getStorage('view')->loadMultiple()) : [];
    foreach ($filter->getViews() as $entry) {
      if (str_contains($entry, '*') && array_filter($view_ids, static fn(string $view_id): bool => Testmode::matchWildcard($entry, $view_id)) === []) {
        $this->messenger()->addWarning($this->t('The wildcard %entry matches no view yet.', ['%entry' => $entry]));
      }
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
   * Gets the views that list an entity type.
   *
   * @param string $entity_type_id
   *   The entity type ID.
   *
   * @return array<string, string>
   *   View labels, keyed by machine name and sorted by label. A view lists
   *   the entity type when its base table belongs to the entity type, or when
   *   it queries a Search API index that holds the entity type.
   */
  protected function viewOptions(string $entity_type_id): array {
    if (!$this->moduleHandler->moduleExists('views')) {
      return [];
    }

    $views_data = Views::viewsData();
    $index_storage = $this->entityTypeManager->hasDefinition('search_api_index') ? $this->entityTypeManager->getStorage('search_api_index') : NULL;

    $options = [];
    foreach ($this->entityTypeManager->getStorage('view')->loadMultiple() as $view_id => $view) {
      $base_table = (string) $view->get('base_table');
      $label = $this->t('@label (@id)', ['@label' => $view->label(), '@id' => $view_id]);

      if ($index_storage !== NULL && str_starts_with($base_table, 'search_api_index_')) {
        $index = $index_storage->load(substr($base_table, strlen('search_api_index_')));

        if ($index instanceof IndexInterface && $index->isValidDatasource('entity:' . $entity_type_id)) {
          $options[(string) $view_id] = (string) $this->t('@label, Search API', ['@label' => $label]);
        }

        continue;
      }

      if (($views_data->get($base_table)['table']['entity type'] ?? NULL) === $entity_type_id) {
        $options[(string) $view_id] = (string) $label;
      }
    }

    natcasesort($options);

    return $options;
  }

  /**
   * Gets the fields of an entity type that the patterns can match.
   *
   * @param string $entity_type_id
   *   The entity type ID.
   *
   * @return array<string, string>
   *   Option labels, keyed by field name. The label field is marked.
   */
  protected function fieldOptions(string $entity_type_id): array {
    try {
      $fields = $this->patternFilter->matchableFields($entity_type_id);
    }
    catch (\InvalidArgumentException) {
      return [];
    }

    $entity_type = $this->entityTypeManager->getDefinition($entity_type_id, FALSE);
    $label_field = $entity_type?->hasKey('label') ? $entity_type->getKey('label') : NULL;

    $options = [];
    foreach ($fields as $name => $label) {
      $options[$name] = $name === $label_field
        ? (string) $this->t('@label (@name), label field', ['@label' => $label, '@name' => $name])
        : (string) $this->t('@label (@name)', ['@label' => $label, '@name' => $name]);
    }

    return $options;
  }

  /**
   * Splits stored entries into picker options and other entries.
   *
   * @param string[] $entries
   *   The stored entries.
   * @param array<string, string> $options
   *   The picker options.
   *
   * @return array{0: string[], 1: string[]}
   *   The entries that are options, and the other entries.
   */
  protected function splitByOptions(array $entries, array $options): array {
    $checked = array_values(array_filter($entries, static fn(string $entry): bool => isset($options[$entry])));

    return [$checked, array_values(array_diff($entries, $checked))];
  }

  /**
   * Gets a list from the checked options and the free text of a picker.
   *
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   * @param string $name
   *   The name of the picker: 'views' or 'fields'.
   *
   * @return string[]
   *   The checked options, then the lines of the free text, without
   *   duplicates.
   */
  protected function submittedList(FormStateInterface $form_state, string $name): array {
    $checked = $form_state->getValue($name);
    $checked = is_array($checked) ? array_values(array_filter(array_map(strval(...), $checked), static fn(string $value): bool => $value !== '' && $value !== '0')) : [];

    return array_values(array_unique(array_merge($checked, Testmode::multilineToArray((string) $form_state->getValue($name . '_other')))));
  }

}
