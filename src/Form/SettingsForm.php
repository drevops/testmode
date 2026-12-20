<?php

declare(strict_types=1);

namespace Drupal\testmode\Form;

use Drupal\Component\Render\FormattableMarkup;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Config\TypedConfigManagerInterface;
use Drupal\Core\Entity\ContentEntityTypeInterface;
use Drupal\Core\Entity\EntityTypeInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Entity\Sql\SqlEntityStorageInterface;
use Drupal\Core\Form\ConfigFormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Link;
use Drupal\Core\Url;
use Drupal\testmode\PatternFilter;
use Drupal\testmode\Testmode;

/**
 * Settings form for a module.
 */
class SettingsForm extends ConfigFormBase {

  public function __construct(
    ConfigFactoryInterface $config_factory,
    TypedConfigManagerInterface $typedConfigManager,
    protected Testmode $testmode,
    protected PatternFilter $patternFilter,
    protected EntityTypeManagerInterface $entityTypeManager,
  ) {
    parent::__construct($config_factory, $typedConfigManager);
  }

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return 'testmode_config_form';
  }

  /**
   * {@inheritdoc}
   */
  protected function getEditableConfigNames(): array {
    // Config is managed by the Testmode class.
    return [];
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state): array {
    $form['description'] = [
      '#markup' => $this->t('Test mode is used to alter existing site data so it does not interfere with tests. For example, a list of content would have only content items created during a test.'),
    ];

    $form['mode'] = [
      '#type' => 'radios',
      '#title' => $this->t('Test mode'),
      '#description' => $this->t('Enable test mode when debugging tests.'),
      '#options' => [1 => $this->t('Enabled'), 0 => $this->t('Disabled')],
      '#default_value' => $this->testmode->isTestMode() ? 1 : 0,
    ];

    $form['entity_types'] = $this->buildEntityTypes();

    $form['search_api_max_items'] = [
      '#type' => 'number',
      '#title' => $this->t('Maximum matching items for Search API views'),
      '#description' => $this->t('Search API cannot match the patterns, so Testmode finds the items that match them in the database and limits the search to the IDs of those items. The search still runs in Search API, with its keywords, filters and sorting. Testmode uses at most this many IDs, starting from the highest, which belong to the newest items.'),
      '#min' => 1,
      '#required' => TRUE,
      '#default_value' => $this->testmode->getSearchApiMaxItems(),
    ];

    return parent::buildForm($form, $form_state);
  }

  /**
   * Builds the views, patterns and field of every entity type.
   *
   * @return array<string, mixed>
   *   The form element.
   */
  protected function buildEntityTypes(): array {
    $like_doc_link = Link::fromTextAndUrl($this->t('MySQL LIKE'), Url::fromUri('https://dev.mysql.com/doc/refman/8.0/en/string-comparison-functions.html#operator_like'))->toString();

    $like_doc = '<ul>';
    $like_doc .= '<li><code>%</code> matches any number of characters, even zero characters.</li>';
    $like_doc .= '<li><code>_</code> matches exactly one character.</li>';
    $like_doc .= '<li><code>\%</code> matches one <code>%</code> character.</li>';
    $like_doc .= '<li><code>\_</code> matches one <code>_</code> character.</li>';
    $like_doc .= '</ul>';

    $element = [
      '#type' => 'details',
      '#title' => $this->t('Entity types'),
      '#description' => $this->t('The views of each content entity type to apply the filtering to, with the patterns that test content matches. Patterns have @like_doc_link syntax: @like_doc In a listed view, items whose label, or the field set for their type, does not match a pattern are filtered out.', [
        '@like_doc_link' => $like_doc_link,
        '@like_doc' => new FormattableMarkup($like_doc, []),
      ]),
      '#tree' => TRUE,
      '#open' => TRUE,
      '#access' => FALSE,
    ];

    foreach ($this->entityTypes() as $entity_type_id => $entity_type) {
      $views = $this->testmode->getViews($entity_type_id);
      $patterns = $this->testmode->getPatterns($entity_type_id);
      $field = $this->testmode->getField($entity_type_id);

      $element['#access'] = TRUE;

      $element[$entity_type_id] = [
        '#type' => 'details',
        '#title' => $this->t('@label (@id)', ['@label' => $entity_type->getLabel(), '@id' => $entity_type_id]),
        '#open' => $views !== [] || $patterns !== [] || $field !== '',
      ];

      $element[$entity_type_id]['views'] = [
        '#type' => 'textarea',
        '#title' => $this->t('Views'),
        '#description' => $this->t('A list of views. One view name per line.'),
        '#rows' => '3',
        '#default_value' => Testmode::arrayToMultiline($views),
      ];

      $element[$entity_type_id]['patterns'] = [
        '#type' => 'textarea',
        '#title' => $this->t('Patterns'),
        '#description' => $this->t('A list of patterns. One pattern per line.'),
        '#rows' => '3',
        '#default_value' => Testmode::arrayToMultiline($patterns),
      ];

      $element[$entity_type_id]['field'] = [
        '#type' => 'textfield',
        '#title' => $this->t('Field'),
        '#description' => $entity_type->hasKey('label')
          ? $this->t('The machine name of the base field that the patterns match. Leave empty to match the %field field.', ['%field' => $entity_type->getKey('label')])
          : $this->t('The machine name of the base field that the patterns match. The entity type has no label field, so the patterns need a field to match.'),
        '#default_value' => $field,
        '#size' => 32,
      ];

      if ($entity_type_id !== 'taxonomy_term') {
        continue;
      }

      // The term overview is not a view, so its flag is a setting of its own.
      $element[$entity_type_id]['list_term'] = [
        '#type' => 'checkbox',
        '#title' => $this->t('Include Taxonomy Terms Overview'),
        '#description' => $this->t('Core Taxonomy Terms Overview page does not use Views. Check this if filtering should apply to this page.'),
        '#default_value' => $this->testmode->getListTerm(),
        '#parents' => ['list_term'],
      ];
    }

    return $element;
  }

  /**
   * {@inheritdoc}
   */
  public function validateForm(array &$form, FormStateInterface $form_state): void {
    parent::validateForm($form, $form_state);

    foreach ($this->entityTypes() as $entity_type_id => $entity_type) {
      $values = $this->entityTypeValues($form_state, $entity_type_id);

      if ($values === NULL || ($values['views'] === [] && $values['patterns'] === [] && $values['field'] === '')) {
        continue;
      }

      try {
        $this->patternFilter->target($entity_type_id, $values['field']);
      }
      catch (\InvalidArgumentException $exception) {
        $form_state->setErrorByName('entity_types][' . $entity_type_id . '][field', $this->t('The views of @label cannot be filtered: @reason', [
          '@label' => $entity_type->getLabel(),
          '@reason' => $exception->getMessage(),
        ]));
      }
    }
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    parent::submitForm($form, $form_state);

    $this->testmode->setListTerm((bool) $form_state->getValue('list_term'));
    $this->testmode->setSearchApiMaxItems((int) ($form_state->getValue('search_api_max_items') ?? $this->testmode->getSearchApiMaxItems()));

    foreach (array_keys($this->entityTypes()) as $entity_type_id) {
      $values = $this->entityTypeValues($form_state, $entity_type_id);

      if ($values === NULL) {
        continue;
      }

      $this->testmode->setViews($entity_type_id, $values['views']);
      $this->testmode->setPatterns($entity_type_id, $values['patterns']);
      $this->testmode->setField($entity_type_id, $values['field']);
    }

    $this->testmode->toggleTestMode((bool) $form_state->getValue('mode'));
  }

  /**
   * Gets the content entity types that the form configures.
   *
   * @return array<string, \Drupal\Core\Entity\ContentEntityTypeInterface>
   *   The content entity types stored in SQL tables, sorted by label and keyed
   *   by ID.
   */
  protected function entityTypes(): array {
    $entity_types = array_filter(
      $this->entityTypeManager->getDefinitions(),
      static fn(EntityTypeInterface $entity_type): bool => $entity_type instanceof ContentEntityTypeInterface && is_subclass_of($entity_type->getStorageClass(), SqlEntityStorageInterface::class),
    );

    uasort($entity_types, static fn(ContentEntityTypeInterface $a, ContentEntityTypeInterface $b): int => strnatcasecmp((string) $a->getLabel(), (string) $b->getLabel()));

    return $entity_types;
  }

  /**
   * Gets the submitted views, patterns and field of an entity type.
   *
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   * @param string $entity_type_id
   *   The entity type ID.
   *
   * @return array{views: string[], patterns: string[], field: string}|null
   *   The values. NULL when the form state holds none for the entity type.
   */
  protected function entityTypeValues(FormStateInterface $form_state, string $entity_type_id): ?array {
    $values = $form_state->getValue(['entity_types', $entity_type_id]);

    if (!is_array($values)) {
      return NULL;
    }

    return [
      'views' => Testmode::multilineToArray((string) ($values['views'] ?? '')),
      'patterns' => Testmode::multilineToArray((string) ($values['patterns'] ?? '')),
      'field' => trim((string) ($values['field'] ?? '')),
    ];
  }

}
