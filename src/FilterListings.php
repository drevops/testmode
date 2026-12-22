<?php

declare(strict_types=1);

namespace Drupal\testmode;

use Drupal\Core\Config\Entity\ConfigEntityInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Extension\ModuleHandlerInterface;
use Drupal\search_api\IndexInterface;

/**
 * Finds the listings of an entity type and the filters that apply to them.
 *
 * A view lists an entity type when its base table is the main table of the
 * entity type, or when it queries a Search API index that holds the entity
 * type.
 */
class FilterListings {

  /**
   * The prefix of the base table of a view on a Search API index.
   */
  protected const SEARCH_API_BASE_TABLE_PREFIX = 'search_api_index_';

  public function __construct(
    protected EntityTypeManagerInterface $entityTypeManager,
    protected FieldPathResolver $resolver,
    protected Testmode $testmode,
    protected ModuleHandlerInterface $moduleHandler,
  ) {
  }

  /**
   * Gets the views that list an entity type.
   *
   * @param string $entity_type_id
   *   The entity type ID.
   *
   * @return array<string, array{label: string, search_api: bool}>
   *   The views keyed by machine name and sorted by label, with whether each
   *   one queries a Search API index.
   */
  public function views(string $entity_type_id): array {
    if (!$this->entityTypeManager->hasDefinition('view')) {
      return [];
    }

    $views = [];
    foreach ($this->entityTypeManager->getStorage('view')->loadMultiple() as $view_id => $view) {
      if ($this->listsEntityType($view, $entity_type_id)) {
        $views[(string) $view_id] = ['label' => (string) $view->label(), 'search_api' => $this->isSearchApiView($view)];
      }
    }

    uasort($views, static fn(array $a, array $b): int => strnatcasecmp($a['label'], $b['label']));

    return $views;
  }

  /**
   * Checks whether a view lists an entity type.
   *
   * @param \Drupal\Core\Config\Entity\ConfigEntityInterface $view
   *   The view config entity.
   * @param string $entity_type_id
   *   The entity type ID.
   *
   * @return bool
   *   TRUE when the view lists the entity type.
   */
  public function listsEntityType(ConfigEntityInterface $view, string $entity_type_id): bool {
    $base_table = (string) $view->get('base_table');

    if (!$this->isSearchApiView($view)) {
      try {
        return $this->resolver->mainTable($entity_type_id) === $base_table;
      }
      catch (\InvalidArgumentException) {
        return FALSE;
      }
    }

    $index = $this->entityTypeManager->getStorage('search_api_index')->load(substr($base_table, strlen(self::SEARCH_API_BASE_TABLE_PREFIX)));

    return $index instanceof IndexInterface && $index->isValidDatasource('entity:' . $entity_type_id);
  }

  /**
   * Gets the views of an entity type that include and exclude lists select.
   *
   * @param string $entity_type_id
   *   The entity type ID.
   * @param string[] $include
   *   View machine names or wildcards.
   * @param string[] $exclude
   *   View machine names or wildcards.
   *
   * @return string[]
   *   The machine names of the views that match an include entry and no
   *   exclude entry.
   */
  public function selectedViews(string $entity_type_id, array $include, array $exclude): array {
    $matches = static fn(array $entries, string $view_id): bool => array_filter($entries, static fn(string $entry): bool => Testmode::matchWildcard($entry, $view_id)) !== [];

    return array_values(array_filter(array_map(strval(...), array_keys($this->views($entity_type_id))), static fn(string $view_id): bool => $matches($include, $view_id) && !$matches($exclude, $view_id)));
  }

  /**
   * Gets the enabled filters that apply to a view of an entity type.
   *
   * @param string $view_id
   *   The machine name of the view.
   * @param string $entity_type_id
   *   The entity type that the view lists.
   *
   * @return \Drupal\testmode\TestmodeFilterInterface[]
   *   The filters, keyed by ID.
   */
  public function filtersForView(string $view_id, string $entity_type_id): array {
    return $this->listingFilters($entity_type_id, $view_id, static fn(TestmodeFilterInterface $filter): bool => $filter->appliesToView($view_id));
  }

  /**
   * Gets the enabled filters that apply to the core terms overview page.
   *
   * @return \Drupal\testmode\TestmodeFilterInterface[]
   *   The filters, keyed by ID.
   */
  public function filtersForTermsOverview(): array {
    return $this->listingFilters('taxonomy_term', NULL, static fn(TestmodeFilterInterface $filter): bool => $filter->includesTermsOverview());
  }

  /**
   * Gets the enabled filters of an entity type that apply to a listing.
   *
   * @param string $entity_type_id
   *   The entity type that the listing lists.
   * @param string|null $view_id
   *   The machine name of the view, or NULL for the terms overview page.
   * @param \Closure(\Drupal\testmode\TestmodeFilterInterface): bool $applies
   *   Returns TRUE when the configuration of a filter selects the listing.
   *
   * @return \Drupal\testmode\TestmodeFilterInterface[]
   *   The filters, keyed by ID.
   *
   * @see hook_testmode_listing_filters_alter()
   */
  protected function listingFilters(string $entity_type_id, ?string $view_id, \Closure $applies): array {
    $available = array_filter($this->testmode->getFilters(), static fn(TestmodeFilterInterface $filter): bool => $filter->status() && $filter->getTargetEntityTypeId() === $entity_type_id);
    $filter_ids = array_map(strval(...), array_keys(array_filter($available, $applies)));

    $this->moduleHandler->alter('testmode_listing_filters', $filter_ids, $entity_type_id, $view_id);

    return array_intersect_key($available, array_flip($filter_ids));
  }

  /**
   * Checks whether a view queries a Search API index.
   *
   * @param \Drupal\Core\Config\Entity\ConfigEntityInterface $view
   *   The view config entity.
   *
   * @return bool
   *   TRUE when the base table of the view is a Search API index and the
   *   Search API module is installed.
   */
  protected function isSearchApiView(ConfigEntityInterface $view): bool {
    return str_starts_with((string) $view->get('base_table'), self::SEARCH_API_BASE_TABLE_PREFIX) && $this->entityTypeManager->hasDefinition('search_api_index');
  }

}
