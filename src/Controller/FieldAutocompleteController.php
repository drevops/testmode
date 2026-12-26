<?php

declare(strict_types=1);

namespace Drupal\testmode\Controller;

use Drupal\Component\Utility\Html;
use Drupal\Core\Controller\ControllerBase;
use Drupal\testmode\FieldPathResolver;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;

/**
 * Suggests the field paths of an entity type for a filter condition.
 */
class FieldAutocompleteController extends ControllerBase {

  /**
   * The maximum number of suggestions.
   */
  protected const LIMIT = 20;

  public function __construct(
    protected FieldPathResolver $resolver,
  ) {
  }

  /**
   * Returns the field paths that match the typed text.
   *
   * @param \Symfony\Component\HttpFoundation\Request $request
   *   The request, with the typed text in the 'q' query parameter.
   * @param string $entity_type_id
   *   The entity type of the filter.
   *
   * @return \Symfony\Component\HttpFoundation\JsonResponse
   *   Up to 20 suggestions, each with the path as the value. The label holds
   *   the field label and the path, after the group for a field of a
   *   referenced entity. A suggestion matches when its label contains the
   *   typed text, case-insensitively.
   */
  public function handle(Request $request, string $entity_type_id): JsonResponse {
    if (!isset($this->resolver->filterableEntityTypes()[$entity_type_id])) {
      return new JsonResponse([]);
    }

    $typed = mb_strtolower(trim((string) $request->query->get('q', '')));
    $own_group = $this->resolver->entityTypeLabel($entity_type_id);
    $suggestions = [];

    foreach ($this->resolver->options($entity_type_id) as $group => $options) {
      foreach ($options as $path => $label) {
        $text = $group === $own_group ? $label : sprintf('%s: %s', $group, $label);

        if ($typed !== '' && !str_contains(mb_strtolower($text), $typed)) {
          continue;
        }

        // Core inserts the label into the menu as HTML.
        $suggestions[] = ['value' => $path, 'label' => Html::escape($text)];

        if (count($suggestions) >= self::LIMIT) {
          break 2;
        }
      }
    }

    return new JsonResponse($suggestions);
  }

}
