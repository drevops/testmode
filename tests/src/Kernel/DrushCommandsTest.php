<?php

declare(strict_types=1);

namespace Drupal\Tests\testmode\Kernel;

use Consolidation\OutputFormatters\FormatterManager;
use Drupal\testmode\Drush\Commands\TestmodeCheckCommand;
use Drupal\testmode\Drush\Commands\TestmodeDisableCommand;
use Drupal\testmode\Drush\Commands\TestmodeEnableCommand;
use Drupal\testmode\Drush\Commands\TestmodeStatusCommand;
use Drupal\testmode\FilterChecker;
use Drush\Event\ConsoleDefinitionsEvent;
use Drush\Listeners\FormatterListener;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\Console\Application;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * Tests the Drush commands.
 *
 * @group Testmode
 */
#[Group('Testmode')]
#[RunTestsInSeparateProcesses]
class DrushCommandsTest extends TestmodeKernelTestBase {

  /**
   * {@inheritdoc}
   *
   * @var string[]
   */
  protected static $modules = ['system', 'user', 'field', 'filter', 'text', 'node', 'taxonomy', 'testmode'];

  /**
   * Tests that the enable and disable commands change the mode.
   *
   * @param class-string<\Drupal\testmode\Drush\Commands\TestmodeEnableCommand|\Drupal\testmode\Drush\Commands\TestmodeDisableCommand> $class
   *   The command class.
   * @param bool $initial
   *   Whether test mode is enabled before the command runs.
   * @param bool $expected_mode
   *   Whether test mode is enabled after the command runs.
   * @param string $expected_message
   *   The message that the command prints.
   */
  #[DataProvider('dataProviderModeCommand')]
  public function testModeCommand(string $class, bool $initial, bool $expected_mode, string $expected_message): void {
    $this->testmode->toggleTestMode($initial);
    $cache = $this->setViewsCacheProbe();

    $tester = new CommandTester($class::create($this->container));

    $this->assertSame(Command::SUCCESS, $tester->execute([], ['capture_stderr_separately' => TRUE]));
    $this->assertSame($expected_mode, $this->testmode->isTestMode());
    $this->assertSame($initial !== $expected_mode, $cache->get('testmode_probe') === FALSE, 'Cached views are invalidated only when the mode changes.');
    $this->assertStringContainsString($expected_message, $tester->getErrorOutput());
    $this->assertSame('', $tester->getDisplay());
  }

  /**
   * Data provider for testModeCommand().
   *
   * @return array<string, array{class-string, bool, bool, string}>
   *   Test cases.
   */
  public static function dataProviderModeCommand(): array {
    return [
      'enable' => [TestmodeEnableCommand::class, FALSE, TRUE, '[OK] Test mode enabled.'],
      'enable, already enabled' => [TestmodeEnableCommand::class, TRUE, TRUE, '[OK] Test mode is already enabled.'],
      'disable' => [TestmodeDisableCommand::class, TRUE, FALSE, '[OK] Test mode disabled.'],
      'disable, already disabled' => [TestmodeDisableCommand::class, FALSE, FALSE, '[OK] Test mode is already disabled.'],
    ];
  }

  /**
   * Tests that the status command reports the settings and filters as JSON.
   */
  public function testStatusCommandJson(): void {
    $this->assertSame([
      'mode' => 'disabled',
      'search_api_max_items' => 100,
      'filters' => [
        'node_title' => [
          'label' => 'Test content',
          'entity_type' => 'node',
          'status' => 'enabled',
          'include' => ['content'],
          'exclude' => [],
          'terms_overview' => FALSE,
          'conditions' => [['field' => 'title', 'operator' => 'LIKE', 'values' => ['[TEST%']]],
        ],
        'taxonomy_term_name' => [
          'label' => 'Test terms',
          'entity_type' => 'taxonomy_term',
          'status' => 'enabled',
          'include' => [],
          'exclude' => [],
          'terms_overview' => TRUE,
          'conditions' => [['field' => 'name', 'operator' => 'LIKE', 'values' => ['[TEST%']]],
        ],
        'user_mail' => [
          'label' => 'Test users',
          'entity_type' => 'user',
          'status' => 'enabled',
          'include' => ['user_admin_people'],
          'exclude' => [],
          'terms_overview' => FALSE,
          'conditions' => [['field' => 'mail', 'operator' => 'LIKE', 'values' => ['%example%']]],
        ],
      ],
    ], json_decode($this->runStatusCommand(['--format' => 'json'])->getDisplay(), TRUE, 512, JSON_THROW_ON_ERROR));
  }

  /**
   * Tests that the status command renders the settings and filters in a table.
   */
  public function testStatusCommandTable(): void {
    $this->testmode->enableTestMode();
    $this->testmode->setSearchApiMaxItems(20);
    $this->saveFilter('qa_pages', 'node', [['type', '=', ['page']], ['title', 'LIKE', ['QA-%', '[QA%']]], ['include' => ['*'], 'exclude' => ['frontpage'], 'status' => FALSE]);

    $output = $this->runStatusCommand([])->getDisplay();

    $this->assertMatchesRegularExpression('/^\s*Test mode\s+enabled\s*$/m', $output);
    $this->assertMatchesRegularExpression('/^\s*Search API items\s+20\s*$/m', $output);
    $this->assertMatchesRegularExpression('/^\s*Filters\s+node_title \(node, enabled\): views: content; conditions: title LIKE \[TEST%\s*$/m', $output);
    $this->assertMatchesRegularExpression('/^\s*qa_pages \(node, disabled\): views: \* except frontpage; conditions: type = page AND title LIKE QA-%\|\[QA%\s*$/m', $output);
    $this->assertMatchesRegularExpression('/^\s*taxonomy_term_name \(taxonomy_term, enabled\): views: terms overview; conditions: name LIKE \[TEST%\s*$/m', $output);
  }

  /**
   * Tests that the check command lists problems and fails when there are any.
   */
  public function testCheckCommand(): void {
    $this->installEntitySchema('user');
    $this->installEntitySchema('node');
    $this->installEntitySchema('taxonomy_term');

    foreach ($this->testmode->getFilters() as $filter) {
      $filter->delete();
    }

    $tester = $this->runCheckCommand();
    $this->assertSame(Command::SUCCESS, $tester->getStatusCode());
    $this->assertStringContainsString('0 enabled filters, no problems.', $tester->getDisplay());

    $this->saveFilter('broken', 'node', [['field_code', 'LIKE', ['QA-%']]]);
    $this->saveFilter('disabled', 'node', [], ['status' => FALSE]);

    $tester = $this->runCheckCommand();
    $output = preg_replace('/\s+/', ' ', $tester->getDisplay());
    $this->assertSame(Command::FAILURE, $tester->getStatusCode());
    $this->assertStringContainsString('broken (broken): Condition 1: Content has no field "field_code".', (string) $output);
    $this->assertStringContainsString('1 of 1 enabled filters have problems. 1 of them matches no items until you fix it.', (string) $output);
    $this->assertStringNotContainsString('disabled', (string) $output, 'Disabled filters are skipped.');
  }

  /**
   * Tests that the status command prints a single field.
   *
   * @param bool $mode
   *   Whether test mode is enabled.
   * @param string $expected
   *   The printed mode.
   */
  #[DataProvider('dataProviderStatusCommandField')]
  public function testStatusCommandField(bool $mode, string $expected): void {
    $this->testmode->toggleTestMode($mode);

    $this->assertSame($expected, trim($this->runStatusCommand(['--field' => 'mode'])->getDisplay()));
  }

  /**
   * Data provider for testStatusCommandField().
   *
   * @return array<string, array{bool, string}>
   *   Test cases.
   */
  public static function dataProviderStatusCommandField(): array {
    return [
      'enabled' => [TRUE, 'enabled'],
      'disabled' => [FALSE, 'disabled'],
    ];
  }

  /**
   * Runs the status command with the formatter options that Drush adds.
   *
   * @param array<string, mixed> $input
   *   The command input.
   *
   * @return \Symfony\Component\Console\Tester\CommandTester
   *   The tester that ran the command.
   */
  protected function runStatusCommand(array $input): CommandTester {
    $formatter_manager = new FormatterManager();
    $formatter_manager->addDefaultFormatters();
    $formatter_manager->addDefaultSimplifiers();

    $command = new TestmodeStatusCommand($this->testmode, $formatter_manager);

    $application = new Application();
    $application->addCommand($command);

    // Drush adds the '--format' and '--field' options through this listener.
    (new FormatterListener($formatter_manager))(new ConsoleDefinitionsEvent($application));

    $tester = new CommandTester($command);
    $this->assertSame(Command::SUCCESS, $tester->execute($input));

    return $tester;
  }

  /**
   * Runs the check command.
   *
   * @return \Symfony\Component\Console\Tester\CommandTester
   *   The tester that ran the command.
   */
  protected function runCheckCommand(): CommandTester {
    $tester = new CommandTester(new TestmodeCheckCommand($this->service(FilterChecker::class), $this->testmode));
    $tester->execute([]);

    return $tester;
  }

}
