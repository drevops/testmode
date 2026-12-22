<?php

declare(strict_types=1);

namespace Drupal\testmode\Entity;

use Drupal\Core\Config\Entity\ConfigEntityBase;
use Drupal\Core\Entity\Attribute\ConfigEntityType;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\testmode\Form\TestmodeFilterDeleteForm;
use Drupal\testmode\Form\TestmodeFilterForm;
use Drupal\testmode\Testmode;
use Drupal\testmode\TestmodeFilterInterface;
use Drupal\testmode\TestmodeFilterListBuilder;

/**
 * Keeps the items of 1 entity type that match all of its conditions.
 */
#[ConfigEntityType(
  id: 'testmode_filter',
  label: new TranslatableMarkup('Testmode filter'),
  label_collection: new TranslatableMarkup('Testmode filters'),
  label_singular: new TranslatableMarkup('Testmode filter'),
  label_plural: new TranslatableMarkup('Testmode filters'),
  config_prefix: 'filter',
  entity_keys: [
    'id' => 'id',
    'label' => 'label',
    'status' => 'status',
  ],
  handlers: [
    'form' => [
      'add' => TestmodeFilterForm::class,
      'edit' => TestmodeFilterForm::class,
      'duplicate' => TestmodeFilterForm::class,
      'delete' => TestmodeFilterDeleteForm::class,
    ],
    'list_builder' => TestmodeFilterListBuilder::class,
  ],
  links: [
    'add-form' => '/admin/config/development/testmode/filter/add',
    'edit-form' => '/admin/config/development/testmode/filter/{testmode_filter}',
    'duplicate-form' => '/admin/config/development/testmode/filter/{testmode_filter}/duplicate',
    'delete-form' => '/admin/config/development/testmode/filter/{testmode_filter}/delete',
  ],
  admin_permission: 'administer site configuration',
  label_count: [
    'singular' => '@count Testmode filter',
    'plural' => '@count Testmode filters',
  ],
  config_export: [
    'id',
    'label',
    'entity_type',
    'applies_to',
    'conditions',
  ],
)]
class TestmodeFilter extends ConfigEntityBase implements TestmodeFilterInterface {

  /**
   * The machine name.
   */
  protected ?string $id = NULL;

  /**
   * The label.
   */
  protected ?string $label = NULL;

  /**
   * The ID of the entity type that the filter applies to.
   */
  protected string $entity_type = '';

  /**
   * The listings that the filter applies to.
   *
   * @var array{include?: string[], exclude?: string[], terms_overview?: bool}
   */
  protected array $applies_to = [];

  /**
   * The conditions.
   *
   * @var list<array{field: string, operator: string, values: list<string>}>
   */
  protected array $conditions = [];

  /**
   * {@inheritdoc}
   */
  public function getTargetEntityTypeId(): string {
    return $this->entity_type;
  }

  /**
   * {@inheritdoc}
   */
  public function setTargetEntityTypeId(string $entity_type_id): static {
    $this->entity_type = $entity_type_id;

    return $this;
  }

  /**
   * {@inheritdoc}
   */
  public function getInclude(): array {
    return $this->applies_to['include'] ?? [];
  }

  /**
   * {@inheritdoc}
   */
  public function setInclude(array|string $views): static {
    $this->applies_to['include'] = Testmode::multilineToArray($views);

    return $this;
  }

  /**
   * {@inheritdoc}
   */
  public function getExclude(): array {
    return $this->applies_to['exclude'] ?? [];
  }

  /**
   * {@inheritdoc}
   */
  public function setExclude(array|string $views): static {
    $this->applies_to['exclude'] = Testmode::multilineToArray($views);

    return $this;
  }

  /**
   * {@inheritdoc}
   */
  public function includesTermsOverview(): bool {
    return (bool) ($this->applies_to['terms_overview'] ?? FALSE);
  }

  /**
   * {@inheritdoc}
   */
  public function setTermsOverview(bool $value): static {
    $this->applies_to['terms_overview'] = $value;

    return $this;
  }

  /**
   * {@inheritdoc}
   */
  public function getConditions(): array {
    return $this->conditions;
  }

  /**
   * {@inheritdoc}
   */
  public function setConditions(array $conditions): static {
    $this->conditions = [];

    foreach ($conditions as $condition) {
      $values = $condition['values'] ?? [];
      $operator = is_string($condition['operator'] ?? NULL) ? $condition['operator'] : 'LIKE';
      $values = Testmode::multilineToArray(is_array($values) ? array_map(strval(...), $values) : (string) $values);

      $this->conditions[] = [
        'field' => is_string($condition['field'] ?? NULL) ? trim($condition['field']) : '',
        'operator' => $operator,
        // The minimum and the maximum of a range can be equal.
        'values' => array_values($operator === 'BETWEEN' ? $values : array_unique($values)),
      ];
    }

    return $this;
  }

  /**
   * {@inheritdoc}
   */
  public function appliesToView(string $view_id): bool {
    $matches = static fn(string $entry): bool => Testmode::matchWildcard($entry, $view_id);

    return array_filter($this->getInclude(), $matches) !== [] && array_filter($this->getExclude(), $matches) === [];
  }

  /**
   * {@inheritdoc}
   */
  public function calculateDependencies(): static {
    parent::calculateDependencies();

    // Uninstalling the module of the entity type deletes the filter.
    $entity_type = $this->entityTypeManager()->getDefinition($this->entity_type, FALSE);
    if ($entity_type !== NULL) {
      $this->addDependency('module', $entity_type->getProvider());
    }

    return $this;
  }

}
