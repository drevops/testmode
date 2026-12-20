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

  $config->set('search_api_max_items', 1000)->save();
}
