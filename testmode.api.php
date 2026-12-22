<?php

/**
 * @file
 * Hooks and other extension points of the Testmode module.
 */

declare(strict_types=1);

use Drupal\Core\Field\FieldStorageDefinitionInterface;
use Drupal\testmode\FilterChecker;
use Drupal\testmode\TestmodeFilterInterface;

/**
 * @defgroup testmode_api Testmode API
 * @{
 * Extend how Testmode filters listings.
 *
 * @section hooks Hooks
 * - hook_testmode_mode_change(): react when test mode turns on or off.
 * - hook_testmode_listing_filters_alter(): change which filters apply to a
 *   listing.
 * - hook_testmode_field_kind_alter(): set the operators that a field offers.
 * - hook_testmode_filter_problems_alter(): add or remove the problems that the
 *   drift check reports.
 *
 * The functions in this file only document the hooks. Implement each hook as a
 * method with the Hook attribute, in a class in the src/Hook directory of a
 * module:
 * @code
 * namespace Drupal\my_module\Hook;
 *
 * use Drupal\Core\Hook\Attribute\Hook;
 *
 * class MyModuleTestmodeHooks {
 *
 *   #[Hook('testmode_mode_change')]
 *   public function modeChange(bool $enabled): void {
 *     // React to the change.
 *   }
 *
 * }
 * @endcode
 *
 * @section filters Filters
 * A filter is a 'testmode_filter' config entity:
 * - A module can ship filters as testmode.filter.<filter ID>.yml files in its
 *   config/install or config/optional directory.
 * - The entity hooks run for filters, such as
 *   hook_ENTITY_TYPE_presave() as 'testmode_filter_presave'.
 *
 * @section queries Queries
 * Testmode adds the 'testmode_filter' tag to the query of each SQL view that
 * it filters, so hook_query_TAG_alter() as 'query_testmode_filter_alter' can
 * alter those queries.
 *
 * A listing that is neither a view nor the terms overview page can apply
 * filters to its own select query. The query selects from the data table of the
 * entity type, or from the base table when there is no data table. Inject the
 * \Drupal\testmode\Testmode and \Drupal\testmode\FilterQuery services:
 * @code
 * $filter = $this->testmode->getFilter('node_title');
 * if ($this->testmode->isTestMode() && $filter?->status()) {
 *   $this->filterQuery->alter($query, 'node', [$filter]);
 * }
 * @endcode
 * @}
 */

/**
 * @addtogroup hooks
 * @{
 */

/**
 * React when test mode turns on or off.
 *
 * Runs after the mode is stored and the cached views are invalidated. It does
 * not run when test mode is already in the requested state, or when the
 * 'testmode.enabled' state is written directly. Uninstalling Testmode turns
 * test mode off, so the hook runs then too.
 *
 * @param bool $enabled
 *   TRUE when test mode turned on, FALSE when it turned off.
 *
 * @see \Drupal\testmode\Testmode::enableTestMode()
 * @see \Drupal\testmode\Testmode::disableTestMode()
 */
function hook_testmode_mode_change(bool $enabled): void {
  // Clear the cache of a listing that is not a view.
  \Drupal::service('cache_tags.invalidator')->invalidateTags(['my_module:listing']);
}

/**
 * Alter which filters apply to a listing.
 *
 * Runs only in test mode, for each entity type that a view lists and for the
 * core terms overview page. A listing with no filter left shows every item.
 *
 * Views are render cached. When the result depends on anything but the
 * parameters, call \Drupal\testmode\Testmode::invalidateCaches() each time it
 * changes.
 *
 * The filter form and the drift check show the configuration of a filter, not
 * the changes that this hook makes.
 *
 * @param string[] $filter_ids
 *   The IDs of the filters that apply. Remove an ID to stop a filter from
 *   applying, or add the ID of another filter. Only IDs of saved, enabled
 *   filters of the same entity type have an effect.
 * @param string $entity_type_id
 *   The ID of the entity type that the listing lists.
 * @param string|null $view_id
 *   The machine name of the view, or NULL for the terms overview page.
 *
 * @see \Drupal\testmode\FilterListings::filtersForView()
 * @see \Drupal\testmode\FilterListings::filtersForTermsOverview()
 */
function hook_testmode_listing_filters_alter(array &$filter_ids, string $entity_type_id, ?string $view_id): void {
  // Filter every content view of my_module with 1 filter only.
  if ($entity_type_id === 'node' && $view_id !== NULL && str_starts_with($view_id, 'my_module_')) {
    $filter_ids = ['my_module_content'];
  }
}

/**
 * Alter the kind of value that a field holds.
 *
 * The kind selects the operators that a condition on the field offers. Testmode
 * derives it from the field type and the database column, so a field type of
 * another module that stores a timestamp as an integer is a 'number'.
 *
 * @param string $kind
 *   The kind, which has to fit the stored value:
 *   - 'text': a string.
 *   - 'number': an integer or a decimal.
 *   - 'timestamp': a Unix timestamp.
 *   - 'datetime': a UTC date string in the 'Y-m-d\TH:i:s' format, or a 'Y-m-d'
 *     date when the 'datetime_type' setting of the field is 'date'.
 *   Testmode also sets 'boolean', 'bundle', 'list' and 'reference' for the
 *   fields that it recognizes. An unknown kind offers the text operators.
 * @param \Drupal\Core\Field\FieldStorageDefinitionInterface $definition
 *   The storage definition of the field.
 * @param string $property
 *   The property of the field that the column stores, such as 'value'.
 *
 * @see \Drupal\testmode\FieldPathResolver::columnKind()
 * @see \Drupal\testmode\ConditionOperators::BY_KIND
 */
function hook_testmode_field_kind_alter(string &$kind, FieldStorageDefinitionInterface $definition, string $property): void {
  // Offer 'is newer than' and 'is older than' on a custom timestamp field.
  if ($definition->getType() === 'my_module_timestamp' && $property === 'value') {
    $kind = 'timestamp';
  }
}

/**
 * Alter the problems that the drift check reports for a filter.
 *
 * The settings page, the status report and the 'testmode:check' Drush command
 * show the problems of enabled filters. The command exits with code 1 when any
 * problem remains.
 *
 * @param array<int, array{severity: string, message: string}> $problems
 *   The problems. The severity is 1 of:
 *   - \Drupal\testmode\FilterChecker::ERROR: the filter matches no item.
 *     Removing the problem hides it, but the filter still matches no item.
 *   - \Drupal\testmode\FilterChecker::WARNING: the filter still works. Use it
 *     for every problem that an implementation adds.
 * @param \Drupal\testmode\TestmodeFilterInterface $filter
 *   The filter.
 *
 * @see \Drupal\testmode\FilterChecker::problems()
 */
function hook_testmode_filter_problems_alter(array &$problems, TestmodeFilterInterface $filter): void {
  // Require every content filter to have a condition on the title.
  if ($filter->getTargetEntityTypeId() === 'node' && !in_array('title', array_column($filter->getConditions(), 'field'), TRUE)) {
    $problems[] = [
      'severity' => FilterChecker::WARNING,
      'message' => 'The filter has no condition on the title.',
    ];
  }
}

/**
 * @} End of "addtogroup hooks".
 */
