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
 * Filters the views of 1 content entity type in test mode.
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
  ],
  handlers: [
    'form' => [
      'add' => TestmodeFilterForm::class,
      'edit' => TestmodeFilterForm::class,
      'delete' => TestmodeFilterDeleteForm::class,
    ],
    'list_builder' => TestmodeFilterListBuilder::class,
  ],
  links: [
    'edit-form' => '/admin/config/development/testmode/filter/{testmode_filter}',
    'delete-form' => '/admin/config/development/testmode/filter/{testmode_filter}/delete',
  ],
  admin_permission: 'administer site configuration',
  label_count: [
    'singular' => '@count Testmode filter',
    'plural' => '@count Testmode filters',
  ],
  config_export: [
    'id',
    'views',
    'patterns',
    'fields',
    'settings',
  ],
)]
class TestmodeFilter extends ConfigEntityBase implements TestmodeFilterInterface {

  /**
   * The ID of the entity type that the filter applies to.
   */
  protected string $id;

  /**
   * The view machine names or wildcards.
   *
   * @var string[]
   */
  protected array $views = [];

  /**
   * The patterns in SQL LIKE format.
   *
   * @var string[]
   */
  protected array $patterns = [];

  /**
   * The field names or wildcards that the patterns match.
   *
   * @var string[]
   */
  protected array $fields = [];

  /**
   * The settings of the entity type of the filter.
   *
   * @var array<string, mixed>
   */
  protected array $settings = [];

  /**
   * {@inheritdoc}
   */
  public function label(): string {
    $entity_type = $this->entityTypeManager()->getDefinition((string) $this->id(), FALSE);

    return $entity_type === NULL ? (string) $this->id() : (string) $entity_type->getLabel();
  }

  /**
   * {@inheritdoc}
   */
  public function getViews(): array {
    return $this->views;
  }

  /**
   * {@inheritdoc}
   */
  public function setViews(array|string $views): static {
    $this->views = Testmode::multilineToArray($views);

    return $this;
  }

  /**
   * {@inheritdoc}
   */
  public function appliesToView(string $view_id): bool {
    foreach ($this->views as $entry) {
      if ($entry === $view_id || (str_contains($entry, '*') && Testmode::matchWildcard($entry, $view_id))) {
        return TRUE;
      }
    }

    return FALSE;
  }

  /**
   * {@inheritdoc}
   */
  public function getPatterns(): array {
    return $this->patterns;
  }

  /**
   * {@inheritdoc}
   */
  public function setPatterns(array|string $patterns): static {
    $this->patterns = Testmode::multilineToArray($patterns);

    return $this;
  }

  /**
   * {@inheritdoc}
   */
  public function getFields(): array {
    return $this->fields;
  }

  /**
   * {@inheritdoc}
   */
  public function setFields(array|string $fields): static {
    $this->fields = Testmode::multilineToArray($fields);

    return $this;
  }

  /**
   * {@inheritdoc}
   */
  public function getSettings(): array {
    return $this->settings;
  }

  /**
   * {@inheritdoc}
   */
  public function getSetting(string $key, mixed $default = NULL): mixed {
    return $this->settings[$key] ?? $default;
  }

  /**
   * {@inheritdoc}
   */
  public function setSetting(string $key, mixed $value): static {
    $this->settings[$key] = $value;

    return $this;
  }

  /**
   * {@inheritdoc}
   */
  public function calculateDependencies(): static {
    parent::calculateDependencies();

    // Uninstalling the module of the entity type deletes the filter.
    $entity_type = $this->entityTypeManager()->getDefinition((string) $this->id(), FALSE);
    if ($entity_type !== NULL) {
      $this->addDependency('module', $entity_type->getProvider());
    }

    return $this;
  }

}
