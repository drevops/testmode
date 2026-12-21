<?php

declare(strict_types=1);

namespace Drupal\testmode;

use Drupal\Core\Config\Entity\ConfigEntityListBuilder;
use Drupal\Core\Entity\EntityInterface;

/**
 * Lists the Testmode filters.
 */
class TestmodeFilterListBuilder extends ConfigEntityListBuilder {

  /**
   * {@inheritdoc}
   *
   * @return array<string, mixed>
   *   The header cells.
   */
  public function buildHeader(): array {
    return [
      'entity_type' => $this->t('Entity type'),
      'views' => $this->t('Views'),
      'patterns' => $this->t('Patterns'),
      'fields' => $this->t('Fields'),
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

    $views = implode(', ', $entity->getViews());
    if ($entity->getSetting('overview', FALSE)) {
      $views = $views === '' ? (string) $this->t('Terms overview') : (string) $this->t('@views and the terms overview', ['@views' => $views]);
    }

    return [
      'entity_type' => $this->t('@label (@id)', ['@label' => $entity->label(), '@id' => $entity->id()]),
      'views' => $views === '' ? $this->t('None') : $views,
      'patterns' => $entity->getPatterns() === [] ? $this->t('None') : implode(', ', $entity->getPatterns()),
      'fields' => $entity->getFields() === [] ? $this->t('Label') : implode(', ', $entity->getFields()),
    ] + parent::buildRow($entity);
  }

  /**
   * {@inheritdoc}
   *
   * @return array<string, mixed>
   *   The render array of the table.
   */
  public function render(): array {
    $build = parent::render();
    $build['table']['#empty'] = $this->t('No filters yet. Add a filter to filter the views of an entity type in test mode.');

    return $build;
  }

}
