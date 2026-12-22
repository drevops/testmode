<?php

/**
 * @file
 * Post update functions for the Testmode module.
 */

declare(strict_types=1);

use Drupal\testmode\Testmode;
use Drupal\testmode\TestmodeFilterInterface;

/**
 * Add the Search API item limit to the Testmode settings.
 */
function testmode_post_update_search_api_max_items(): void {
  $config = \Drupal::configFactory()->getEditable('testmode.settings');

  if ($config->get('search_api_max_items') !== NULL) {
    return;
  }

  $config->set('search_api_max_items', 100)->save();
}

/**
 * Move the node, term and user settings into Testmode filters.
 */
function testmode_post_update_filters(): string {
  $config = \Drupal::configFactory()->getEditable('testmode.settings');
  $entity_type_manager = \Drupal::entityTypeManager();
  $storage = $entity_type_manager->getStorage('testmode_filter');

  // Each 2.x type matched 1 fixed field, which becomes the 1 condition.
  $legacy = [
    'node_title' => ['node', 'Test content', 'views_node', 'pattern_node', 'title'],
    'taxonomy_term_name' => ['taxonomy_term', 'Test terms', 'views_term', 'pattern_term', 'name'],
    'user_mail' => ['user', 'Test users', 'views_user', 'pattern_user', 'mail'],
  ];

  $terms_overview = (bool) ($config->get('list_term') ?? TRUE);
  $moved = [];

  foreach ($legacy as $id => [$entity_type_id, $label, $views_key, $patterns_key, $field]) {
    $views = $config->get($views_key);
    $patterns = $config->get($patterns_key);
    $config->clear($views_key)->clear($patterns_key);

    if (($views === NULL && $patterns === NULL) || !$entity_type_manager->hasDefinition($entity_type_id) || $storage->load($id) !== NULL) {
      continue;
    }

    $filter = $storage->create(['id' => $id, 'label' => $label, 'entity_type' => $entity_type_id]);

    if (!$filter instanceof TestmodeFilterInterface) {
      continue;
    }

    $patterns = is_array($patterns) ? Testmode::multilineToArray(array_map(strval(...), $patterns)) : [];

    // 2.x left the views of a type without patterns unfiltered.
    $filter
      ->setInclude(is_array($views) ? array_map(strval(...), $views) : [])
      ->setExclude([])
      ->setTermsOverview($entity_type_id === 'taxonomy_term' && $terms_overview)
      ->setConditions([['field' => $field, 'operator' => 'LIKE', 'values' => $patterns]])
      ->setStatus($patterns !== [])
      ->save();

    $moved[] = $id;
  }

  $config->clear('list_term')->save();

  return $moved === []
    ? 'Removed the 2.x settings of Testmode. No filter was created.'
    : sprintf('Moved the 2.x settings of Testmode into the filters: %s.', implode(', ', $moved));
}
