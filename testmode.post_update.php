<?php

/**
 * @file
 * Post update functions for the Testmode module.
 */

declare(strict_types=1);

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

  // User patterns matched the mail address, so the user filter keeps it.
  $legacy = [
    'node' => ['views_node', 'pattern_node', []],
    'taxonomy_term' => ['views_term', 'pattern_term', []],
    'user' => ['views_user', 'pattern_user', ['mail']],
  ];

  $overview = $config->get('list_term') ?? TRUE;
  $created = [];

  foreach ($legacy as $entity_type_id => [$views_key, $patterns_key, $fields]) {
    $views = $config->get($views_key);
    $patterns = $config->get($patterns_key);
    $config->clear($views_key)->clear($patterns_key);

    if ($views === NULL && $patterns === NULL) {
      continue;
    }

    $views = is_array($views) ? array_values($views) : [];
    $patterns = is_array($patterns) ? array_values($patterns) : [];
    $settings = $entity_type_id === 'taxonomy_term' ? ['overview' => (bool) $overview] : [];

    if (!$entity_type_manager->hasDefinition($entity_type_id) || $storage->load($entity_type_id) !== NULL) {
      continue;
    }

    if ($views === [] && $patterns === [] && !in_array(TRUE, $settings, TRUE)) {
      continue;
    }

    $storage->create(['id' => $entity_type_id, 'views' => $views, 'patterns' => $patterns, 'fields' => $fields, 'settings' => $settings])->save();
    $created[] = $entity_type_id;
  }

  $config->clear('list_term')->save();

  return $created === []
    ? 'Removed the 2.x settings of Testmode, which held no views or patterns.'
    : sprintf('Moved the 2.x settings of Testmode into the filters of: %s.', implode(', ', $created));
}
