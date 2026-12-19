<?php

declare(strict_types=1);

namespace Drupal\Tests\testmode\Functional;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the filtering of the core taxonomy term overview.
 *
 * @group Testmode
 */
#[Group('Testmode')]
#[RunTestsInSeparateProcesses]
class TermOverviewTest extends TestmodeFunctionalTestBase {

  /**
   * {@inheritdoc}
   *
   * @var string[]
   */
  protected static $modules = ['taxonomy', 'views', 'dynamic_page_cache'];

  /**
   * Tests the first overview page with and without test mode.
   *
   * The overview shows 10 terms per page, and the matching terms sort after
   * the other ones, so they are on the first page only when filtered.
   *
   * @param bool $list_term
   *   Whether the term overview is configured for filtering.
   */
  #[DataProvider('dataProviderTermOverview')]
  public function testTermOverview(bool $list_term): void {
    $this->config('taxonomy.settings')->set('terms_per_page_admin', 10)->save();

    $labels = $this->createEntities('term', 20);

    $this->testmode->setTermPatterns($this->patterns('term'));
    $this->testmode->setListTerm($list_term);

    $this->drupalLoginAdmin();

    $this->drupalGet('/admin/structure/taxonomy/manage/testmode_tags/overview');
    $this->assertSession()->responseHeaderContains('X-Drupal-Dynamic-Cache', 'UNCACHEABLE');
    $this->assertLabels([$labels['other'][0]], $labels['matching']);

    $this->testmode->enableTestMode();

    $this->drupalGet('/admin/structure/taxonomy/manage/testmode_tags/overview');
    $this->assertSession()->responseHeaderContains('X-Drupal-Dynamic-Cache', 'UNCACHEABLE');

    if ($list_term) {
      $this->assertLabels($labels['matching'], $labels['other']);

      return;
    }

    $this->assertLabels([$labels['other'][0]], $labels['matching']);
  }

  /**
   * Data provider for testTermOverview().
   *
   * @return array<string, array<int, bool>>
   *   Test cases.
   */
  public static function dataProviderTermOverview(): array {
    return [
      'overview listed' => [TRUE],
      'overview not listed' => [FALSE],
    ];
  }

}
