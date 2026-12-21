<?php

declare(strict_types=1);

namespace Drupal\Tests\testmode\Kernel;

use Consolidation\OutputFormatters\FormatterManager;
use Drupal\testmode\Drush\Commands\TestmodeDisableCommand;
use Drupal\testmode\Drush\Commands\TestmodeEnableCommand;
use Drupal\testmode\Drush\Commands\TestmodeStatusCommand;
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
   *
   * @param bool $mode
   *   Whether test mode is enabled.
   * @param int $limit
   *   The Search API item limit.
   * @param array<string, array<string, mixed>> $filters
   *   Values of filters to save before the command runs, keyed by ID.
   * @param array<string, mixed> $expected
   *   The decoded JSON output.
   */
  #[DataProvider('dataProviderStatusCommandJson')]
  public function testStatusCommandJson(bool $mode, int $limit, array $filters, array $expected): void {
    $this->testmode->toggleTestMode($mode);
    $this->testmode->setSearchApiMaxItems($limit);

    foreach ($filters as $entity_type_id => $values) {
      $this->setFilter($entity_type_id, $values);
    }

    $tester = $this->runStatusCommand(['--format' => 'json']);

    $this->assertSame($expected, json_decode($tester->getDisplay(), TRUE, 512, JSON_THROW_ON_ERROR));
  }

  /**
   * Data provider for testStatusCommandJson().
   *
   * @return array<string, array{bool, int, array<string, array<string, mixed>>, array<string, mixed>}>
   *   Test cases.
   */
  public static function dataProviderStatusCommandJson(): array {
    $node = ['views' => ['content'], 'patterns' => ['[TEST%'], 'fields' => [], 'settings' => []];
    $term = ['views' => [], 'patterns' => ['[TEST%'], 'fields' => [], 'settings' => ['overview' => TRUE]];
    $user = ['views' => ['user_admin_people'], 'patterns' => ['%example%'], 'fields' => ['mail'], 'settings' => []];

    return [
      'defaults, disabled' => [
        FALSE,
        100,
        [],
        [
          'mode' => 'disabled',
          'search_api_max_items' => 100,
          'filters' => ['node' => $node, 'taxonomy_term' => $term, 'user' => $user],
        ],
      ],
      'custom, enabled' => [
        TRUE,
        20,
        [
          'node' => ['views' => ['content', 'frontpage'], 'patterns' => ['[TEST%', '[OTHERTEST%']],
          'media' => ['views' => ['media_*'], 'fields' => ['name']],
        ],
        [
          'mode' => 'enabled',
          'search_api_max_items' => 20,
          'filters' => [
            'media' => ['views' => ['media_*'], 'patterns' => [], 'fields' => ['name'], 'settings' => []],
            'node' => ['views' => ['content', 'frontpage'], 'patterns' => ['[TEST%', '[OTHERTEST%'], 'fields' => [], 'settings' => []],
            'taxonomy_term' => $term,
            'user' => $user,
          ],
        ],
      ],
    ];
  }

  /**
   * Tests that the status command renders the settings and filters in a table.
   */
  public function testStatusCommandTable(): void {
    $this->testmode->enableTestMode();
    $this->setFilter('taxonomy_term', ['settings' => ['overview' => FALSE]]);
    $this->setFilter('node', ['views' => ['content', 'frontpage']]);

    $output = $this->runStatusCommand([])->getDisplay();

    $this->assertMatchesRegularExpression('/^\s*Test mode\s+enabled\s*$/m', $output);
    $this->assertMatchesRegularExpression('/^\s*Search API items\s+100\s*$/m', $output);
    $this->assertMatchesRegularExpression('/^\s*Filters\s+node: views: content, frontpage; patterns: \[TEST%; fields: label\s*$/m', $output);
    $this->assertMatchesRegularExpression('/^\s*taxonomy_term: views: ; patterns: \[TEST%; fields: label\s*$/m', $output);
    $this->assertMatchesRegularExpression('/^\s*user: views: user_admin_people; patterns: %example%; fields: mail\s*$/m', $output);

    $this->setFilter('taxonomy_term', ['settings' => ['overview' => TRUE]]);

    $this->assertMatchesRegularExpression('/^\s*taxonomy_term: views: ; patterns: \[TEST%; fields: label; overview\s*$/m', $this->runStatusCommand([])->getDisplay(), 'Enabled settings are listed at the end.');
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

}
