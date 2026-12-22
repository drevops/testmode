<?php

declare(strict_types=1);

namespace Drupal\testmode;

use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Config\Entity\ConfigEntityListBuilder;
use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Entity\EntityStorageInterface;
use Drupal\Core\Entity\EntityTypeInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Lists the Testmode filters with their listings, conditions and problems.
 *
 * @phpstan-consistent-constructor
 */
class TestmodeFilterListBuilder extends ConfigEntityListBuilder {

  public function __construct(
    EntityTypeInterface $entity_type,
    EntityStorageInterface $storage,
    protected FieldPathResolver $resolver,
    protected FilterChecker $checker,
  ) {
    parent::__construct($entity_type, $storage);
  }

  /**
   * {@inheritdoc}
   */
  public static function createInstance(ContainerInterface $container, EntityTypeInterface $entity_type): static {
    return new static(
      $entity_type,
      $container->get('entity_type.manager')->getStorage($entity_type->id()),
      $container->get(FieldPathResolver::class),
      $container->get(FilterChecker::class),
    );
  }

  /**
   * {@inheritdoc}
   *
   * @return array<string, mixed>
   *   The header cells.
   */
  public function buildHeader(): array {
    return [
      'label' => $this->t('Filter'),
      'entity_type' => $this->t('Entity type'),
      'applies_to' => $this->t('Applies to'),
      'conditions' => $this->t('Conditions'),
      'status' => $this->t('Status'),
    ] + parent::buildHeader();
  }

  /**
   * {@inheritdoc}
   *
   * @return array<string, mixed>
   *   The row cells.
   */
  public function buildRow(EntityInterface $entity): array {
    if (!$entity instanceof TestmodeFilterInterface) {
      return parent::buildRow($entity);
    }

    $entity_type_id = $entity->getTargetEntityTypeId();

    return [
      'label' => ['data' => ['#markup' => $this->t('<strong>@label</strong><br><small>@id</small>', ['@label' => $entity->label(), '@id' => $entity->id()])]],
      'entity_type' => $this->resolver->entityTypeLabel($entity_type_id),
      'applies_to' => $this->appliesTo($entity),
      'conditions' => [
        'data' => [
          '#theme' => 'item_list',
          '#items' => array_map(fn(array $condition): string => $this->conditionText($entity_type_id, $condition), $entity->getConditions()),
          '#empty' => $this->t('None'),
        ],
      ],
      'status' => ['data' => $this->status($entity)],
    ] + parent::buildRow($entity);
  }

  /**
   * {@inheritdoc}
   *
   * @return array<string, array<string, mixed>>
   *   The operations.
   */
  protected function getDefaultOperations(EntityInterface $entity, ?CacheableMetadata $cacheability = NULL): array {
    $operations = parent::getDefaultOperations($entity, $cacheability);

    if ($entity->access('update') && $entity->hasLinkTemplate('duplicate-form')) {
      $operations['duplicate'] = [
        'title' => $this->t('Duplicate'),
        'weight' => 20,
        'url' => $this->ensureDestination($entity->toUrl('duplicate-form')),
      ];
    }

    return $operations;
  }

  /**
   * {@inheritdoc}
   *
   * @return array<string, mixed>
   *   The render array of the table.
   */
  public function render(): array {
    $build = parent::render();
    $build['table']['#empty'] = $this->t('There are no filters. Add a filter to keep only test content in your listings while test mode is enabled.');

    return $build;
  }

  /**
   * Describes the listings that a filter applies to.
   *
   * @param \Drupal\testmode\TestmodeFilterInterface $filter
   *   The filter.
   *
   * @return string
   *   The include and exclude entries and the terms overview page.
   */
  protected function appliesTo(TestmodeFilterInterface $filter): string {
    $include = $filter->getInclude();
    $parts = [];

    if ($include === ['*']) {
      $parts[] = (string) $this->t('All @label views', ['@label' => $this->resolver->entityTypeLabel($filter->getTargetEntityTypeId())]);
    }
    elseif ($include !== []) {
      $parts[] = implode(', ', $include);
    }

    if ($filter->getExclude() !== []) {
      $parts[] = (string) $this->t('except @views', ['@views' => implode(', ', $filter->getExclude())]);
    }

    if ($filter->includesTermsOverview()) {
      $parts[] = $parts === [] ? (string) $this->t('The terms overview page') : (string) $this->t('and the terms overview page');
    }

    return $parts === [] ? (string) $this->t('No listing') : implode(' ', $parts);
  }

  /**
   * Describes a condition.
   *
   * @param string $entity_type_id
   *   The entity type ID.
   * @param array{field: string, operator: string, values: list<string>} $condition
   *   The condition.
   *
   * @return string
   *   The field label, the operator and the values, as 'Title matches
   *   pattern [TEST%'.
   */
  protected function conditionText(string $entity_type_id, array $condition): string {
    $operator = $condition['operator'];
    $label = sprintf('%s %s', $this->resolver->label($entity_type_id, $condition['field']), ConditionOperators::labels()[$operator] ?? $operator);

    if (ConditionOperators::valueCount($operator) === 0) {
      return $label;
    }

    $choices = in_array($operator, ['=', '!='], TRUE) ? $this->resolver->choices($entity_type_id, $condition['field']) : NULL;
    $values = array_map(static fn(string $value): string => $choices[$value] ?? $value, $condition['values']);

    return sprintf('%s %s', $label, implode($operator === 'BETWEEN' ? ' and ' : ' or ', $values));
  }

  /**
   * Builds the status cell of a filter.
   *
   * @param \Drupal\testmode\TestmodeFilterInterface $filter
   *   The filter.
   *
   * @return array<string, mixed>
   *   'Enabled' or 'Disabled', or the problems of an enabled filter.
   */
  protected function status(TestmodeFilterInterface $filter): array {
    if (!$filter->status()) {
      return ['#markup' => $this->t('Disabled')];
    }

    $problems = $this->checker->problems($filter);

    if ($problems === []) {
      return ['#markup' => $this->t('Enabled')];
    }

    $has_error = in_array(FilterChecker::ERROR, array_column($problems, 'severity'), TRUE);

    return [
      'summary' => [
        '#markup' => $this->formatPlural(count($problems), '1 problem', '@count problems'),
      ],
      'problems' => [
        '#theme' => 'item_list',
        '#items' => array_column($problems, 'message'),
      ],
      'note' => [
        '#markup' => $has_error ? '<p>' . $this->t('Matches no items until you fix it.') . '</p>' : '',
      ],
    ];
  }

}
