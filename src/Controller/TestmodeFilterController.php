<?php

declare(strict_types=1);

namespace Drupal\testmode\Controller;

use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Link;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\Url;
use Drupal\testmode\PatternFilter;
use Drupal\testmode\Testmode;
use Drupal\testmode\TestmodeFilterInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Lists the entity types that a new filter can apply to.
 */
class TestmodeFilterController extends ControllerBase {

  public function __construct(
    protected Testmode $testmode,
    protected PatternFilter $patternFilter,
  ) {
  }

  /**
   * Lists the entity types without a filter, each linked to its add form.
   *
   * @return array<string, mixed>
   *   The render array.
   */
  public function addPage(): array {
    $items = [];

    foreach ($this->patternFilter->filterableEntityTypes() as $entity_type_id => $entity_type) {
      if ($this->testmode->getFilter($entity_type_id) instanceof TestmodeFilterInterface) {
        continue;
      }

      $items[$entity_type_id] = Link::fromTextAndUrl(
        $this->t('@label (@id)', ['@label' => $entity_type->getLabel(), '@id' => $entity_type_id]),
        Url::fromRoute('entity.testmode_filter.add_form', ['entity_type_id' => $entity_type_id]),
      );
    }

    return [
      'description' => [
        '#markup' => $this->t('Choose the entity type whose views the filter applies to.'),
      ],
      'entity_types' => [
        '#theme' => 'item_list',
        '#items' => $items,
        '#empty' => $this->t('Every entity type that test mode can filter already has a filter.'),
      ],
      '#cache' => [
        'tags' => ['config:testmode_filter_list', 'entity_types'],
      ],
    ];
  }

  /**
   * Gets the title of the add form of a filter.
   *
   * @param string $entity_type_id
   *   The ID of the entity type that the filter applies to.
   *
   * @return \Drupal\Core\StringTranslation\TranslatableMarkup
   *   The title.
   */
  public function addTitle(string $entity_type_id): TranslatableMarkup {
    $entity_type = $this->patternFilter->filterableEntityTypes()[$entity_type_id] ?? NULL;

    if ($entity_type === NULL) {
      throw new NotFoundHttpException();
    }

    return $this->t('Add a filter for @label', ['@label' => $entity_type->getLabel()]);
  }

}
