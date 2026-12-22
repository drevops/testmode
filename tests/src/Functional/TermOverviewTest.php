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
   * The overview shows 10 terms per page, and the matching terms have a
   * higher weight than the other ones, so they are on the first page only
   * when filtered.
   *
   * @param bool $terms_overview
   *   Whether the filter applies to the terms overview page.
   */
  #[DataProvider('dataProviderTermOverview')]
  public function testTermOverview(bool $terms_overview): void {
    $this->config('taxonomy.settings')->set('terms_per_page_admin', 10)->save();

    $labels = $this->createEntities('term', 20);

    $this->filterByPatterns('term', $this->patterns('term'), ['include' => [], 'terms_overview' => $terms_overview]);

    $this->drupalLoginAdmin();

    $this->drupalGet('/admin/structure/taxonomy/manage/testmode_tags/overview');
    $this->assertSession()->responseHeaderContains('X-Drupal-Dynamic-Cache', 'UNCACHEABLE');
    $this->assertFirstPage($labels);

    $this->testmode->enableTestMode();

    $this->drupalGet('/admin/structure/taxonomy/manage/testmode_tags/overview');
    $this->assertSession()->responseHeaderContains('X-Drupal-Dynamic-Cache', 'UNCACHEABLE');

    if ($terms_overview) {
      $this->assertLabels($labels['matching'], $labels['other']);

      return;
    }

    $this->assertFirstPage($labels);
  }

  /**
   * Data provider for testTermOverview().
   *
   * @return array<string, array<int, bool>>
   *   Test cases.
   */
  public static function dataProviderTermOverview(): array {
    return [
      'terms overview on' => [TRUE],
      'terms overview off' => [FALSE],
    ];
  }

  /**
   * Asserts that the page shows other terms and no matching term.
   *
   * @param array{matching: string[], other: string[]} $labels
   *   The labels from createEntities().
   */
  protected function assertFirstPage(array $labels): void {
    $text = $this->getSession()->getPage()->getText();
    $shown = array_filter($labels['other'], static fn(string $label): bool => str_contains($text, $label));

    $this->assertNotEmpty($shown);
    $this->assertLabels([], $labels['matching']);
  }

}
