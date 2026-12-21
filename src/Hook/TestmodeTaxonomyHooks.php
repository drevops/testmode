<?php

declare(strict_types=1);

namespace Drupal\testmode\Hook;

use Drupal\Core\Database\Query\AlterableInterface;
use Drupal\Core\Database\Query\SelectInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Routing\RouteMatchInterface;
use Drupal\testmode\PatternFilter;
use Drupal\testmode\Testmode;

/**
 * Filters the core taxonomy term overview by the term patterns in test mode.
 */
class TestmodeTaxonomyHooks {

  public function __construct(
    protected Testmode $testmode,
    protected PatternFilter $patternFilter,
    protected RouteMatchInterface $routeMatch,
  ) {
  }

  /**
   * Implements hook_query_TAG_alter() for the 'taxonomy_term_access' tag.
   */
  #[Hook('query_taxonomy_term_access_alter')]
  public function queryTaxonomyTermAccessAlter(AlterableInterface $query): void {
    if (!$query instanceof SelectInterface) {
      return;
    }

    // The term overview is not a view, so only its route identifies it.
    if ($this->routeMatch->getRouteName() !== 'entity.taxonomy_vocabulary.overview_form') {
      return;
    }

    if (!$this->testmode->isTestMode() || !$this->testmode->getFilter('taxonomy_term')?->getSetting('overview', FALSE)) {
      return;
    }

    // The term tree query selects 1 row per term from the term data table, in
    // the default language, so the condition goes on that table directly.
    $this->patternFilter->addCondition($query, 'taxonomy_term');
  }

}
