<?php

declare(strict_types=1);

namespace Drupal\Tests\testmode\Kernel;

use Drupal\Core\Database\Query\AlterableInterface;
use Drupal\Core\Logger\RfcLogLevel;
use Drupal\Core\Routing\RouteObjectInterface;
use Drupal\taxonomy\Entity\Term;
use Drupal\taxonomy\Entity\Vocabulary;
use Drupal\taxonomy\TermInterface;
use Drupal\testmode\Hook\TestmodeTaxonomyHooks;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Symfony\Component\Routing\Route;

/**
 * Tests the filtering that TestmodeTaxonomyHooks adds to the term overview.
 *
 * @group Testmode
 */
#[Group('Testmode')]
#[RunTestsInSeparateProcesses]
class TermOverviewQueryAlterTest extends TestmodeKernelTestBase {

  /**
   * {@inheritdoc}
   *
   * @var string[]
   */
  protected static $modules = ['system', 'user', 'field', 'filter', 'text', 'taxonomy', 'testmode'];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $this->installEntitySchema('user');
    $this->installEntitySchema('taxonomy_term');
    $this->installConfig(['filter']);

    Vocabulary::create(['vid' => 'tags', 'name' => 'Tags'])->save();

    foreach (['[TEST] Term 1', '[OTHERTEST] Term 2', 'Term 3', 'Term [TEST] 4'] as $name) {
      Term::create(['vid' => 'tags', 'name' => $name])->save();
    }

    foreach ($this->testmode->getFilters() as $filter) {
      $filter->delete();
    }
  }

  /**
   * Tests which term trees are filtered.
   *
   * @param string $route_name
   *   The route of the current request.
   * @param bool $terms_overview
   *   Whether the filter applies to the terms overview page.
   * @param bool $mode
   *   Whether test mode is enabled.
   * @param string[] $patterns
   *   The patterns of the filter.
   * @param string[] $expected
   *   The expected term names, sorted.
   */
  #[DataProvider('dataProviderTermOverview')]
  public function testTermOverview(string $route_name, bool $terms_overview, bool $mode, array $patterns, array $expected): void {
    $this->saveFilter('terms', 'taxonomy_term', [['name', 'LIKE', $patterns]], ['include' => [], 'terms_overview' => $terms_overview]);
    $this->testmode->toggleTestMode($mode);

    $this->pushRoute($route_name);

    $storage = $this->container->get('entity_type.manager')->getStorage('taxonomy_term');
    $storage->resetCache();

    $names = [];
    foreach ($storage->loadTree('tags', 0, NULL, TRUE) as $term) {
      if (!$term instanceof TermInterface) {
        throw new \UnexpectedValueException('The term tree holds no term entity.');
      }

      $names[] = (string) $term->label();
    }
    sort($names);

    $this->assertSame($expected, $names);
  }

  /**
   * Data provider for testTermOverview().
   *
   * @return array<string, array<int, mixed>>
   *   Test cases.
   */
  public static function dataProviderTermOverview(): array {
    $all = ['Term 3', 'Term [TEST] 4', '[OTHERTEST] Term 2', '[TEST] Term 1'];
    $matching = ['[OTHERTEST] Term 2', '[TEST] Term 1'];
    $patterns = ['[TEST%', '[OTHERTEST%'];

    return [
      'overview, on, test mode' => ['entity.taxonomy_vocabulary.overview_form', TRUE, TRUE, $patterns, $matching],
      'overview, on, no test mode' => ['entity.taxonomy_vocabulary.overview_form', TRUE, FALSE, $patterns, $all],
      'overview, off, test mode' => ['entity.taxonomy_vocabulary.overview_form', FALSE, TRUE, $patterns, $all],
      'overview, on, test mode, no patterns' => ['entity.taxonomy_vocabulary.overview_form', TRUE, TRUE, [], []],
      'other route, on, test mode' => ['entity.taxonomy_term.canonical', TRUE, TRUE, $patterns, $all],
    ];
  }

  /**
   * Tests that a filter with errors leaves the overview empty.
   */
  public function testFilterWithErrorsMatchesNothing(): void {
    $records = [];
    $logger = $this->createMock(LoggerInterface::class);
    $logger->method('log')->willReturnCallback(static function (mixed $level, string|\Stringable $message, array $context = []) use (&$records): void {
      $records[] = [$level, (string) $message, $context];
    });
    $this->container->get('logger.factory')->addLogger($logger);

    // A field of a module that was uninstalled stays in the filter.
    $this->saveFilter('terms', 'taxonomy_term', [['field_removed', 'LIKE', ['[TEST%']]], ['include' => [], 'terms_overview' => TRUE]);
    $this->testmode->enableTestMode();
    $this->pushRoute('entity.taxonomy_vocabulary.overview_form');

    $storage = $this->container->get('entity_type.manager')->getStorage('taxonomy_term');
    $storage->resetCache();

    $this->assertCount(0, $storage->loadTree('tags', 0, NULL, TRUE));

    $warnings = array_values(array_filter($records, static fn(array $record): bool => $record[0] === RfcLogLevel::WARNING && ($record[2]['channel'] ?? NULL) === 'testmode'));
    $this->assertCount(1, $warnings);
    $this->assertSame('The Testmode filter @label matches no item: @errors', $warnings[0][1]);
    $this->assertSame('Condition 1: Taxonomy term has no field "field_removed".', $warnings[0][2]['@errors']);
  }

  /**
   * Tests that a tagged query that is not a select is left as it is.
   */
  public function testOtherQueryIgnored(): void {
    $this->saveFilter('terms', 'taxonomy_term', [['name', 'LIKE', ['[TEST%']]], ['terms_overview' => TRUE]);
    $this->testmode->enableTestMode();
    $this->pushRoute('entity.taxonomy_vocabulary.overview_form');

    $query = $this->createMock(AlterableInterface::class);
    $query->expects($this->never())->method($this->anything());

    $this->service(TestmodeTaxonomyHooks::class)->queryTaxonomyTermAccessAlter($query);
  }

  /**
   * Pushes a request for a route onto the request stack.
   *
   * @param string $route_name
   *   The route name.
   */
  protected function pushRoute(string $route_name): void {
    $request = Request::create('/');
    $request->setSession(new Session(new MockArraySessionStorage()));
    $request->attributes->set(RouteObjectInterface::ROUTE_NAME, $route_name);
    $request->attributes->set(RouteObjectInterface::ROUTE_OBJECT, new Route('/'));
    $this->container->get('request_stack')->push($request);
  }

}
