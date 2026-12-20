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
   * Tests that the status command reports the mode and the settings as JSON.
   *
   * @param bool $mode
   *   Whether test mode is enabled.
   * @param array<string, mixed> $settings
   *   Values of 'testmode.settings' to save before the command runs.
   * @param array<string, mixed> $expected
   *   The decoded JSON output.
   */
  #[DataProvider('dataProviderStatusCommandJson')]
  public function testStatusCommandJson(bool $mode, array $settings, array $expected): void {
    $this->testmode->toggleTestMode($mode);
    $this->saveSettings($settings);

    $tester = $this->runStatusCommand(['--format' => 'json']);

    $this->assertSame($expected, json_decode($tester->getDisplay(), TRUE, 512, JSON_THROW_ON_ERROR));
  }

  /**
   * Data provider for testStatusCommandJson().
   *
   * @return array<string, array{bool, array<string, mixed>, array<string, mixed>}>
   *   Test cases.
   */
  public static function dataProviderStatusCommandJson(): array {
    return [
      'defaults, disabled' => [
        FALSE,
        [],
        [
          'mode' => 'disabled',
          'list_term' => TRUE,
          'entity_types' => [
            'node' => ['views' => ['content'], 'patterns' => ['[TEST%'], 'field' => ''],
            'taxonomy_term' => ['views' => [], 'patterns' => ['[TEST%'], 'field' => ''],
            'user' => ['views' => ['user_admin_people'], 'patterns' => ['%example%'], 'field' => 'mail'],
          ],
        ],
      ],
      'custom, enabled' => [
        TRUE,
        [
          'list_term' => FALSE,
          'entity_types' => [
            'node' => ['views' => ['content', 'frontpage'], 'patterns' => ['[TEST%', '[OTHERTEST%'], 'field' => ''],
            'media' => ['views' => ['media'], 'patterns' => [], 'field' => 'name'],
          ],
        ],
        [
          'mode' => 'enabled',
          'list_term' => FALSE,
          'entity_types' => [
            'node' => ['views' => ['content', 'frontpage'], 'patterns' => ['[TEST%', '[OTHERTEST%'], 'field' => ''],
            'media' => ['views' => ['media'], 'patterns' => [], 'field' => 'name'],
          ],
        ],
      ],
    ];
  }

  /**
   * Tests that the status command renders the settings in a table.
   */
  public function testStatusCommandTable(): void {
    $this->testmode->enableTestMode();
    $this->testmode->setListTerm(FALSE);
    $this->testmode->setViews('node', ['content', 'frontpage']);

    $output = $this->runStatusCommand([])->getDisplay();

    $this->assertMatchesRegularExpression('/^\s*Test mode\s+enabled\s*$/m', $output);
    $this->assertMatchesRegularExpression('/^\s*Terms overview\s+no\s*$/m', $output);
    $this->assertMatchesRegularExpression('/^\s*Entity types\s+node: views: content, frontpage; patterns: \[TEST%; field: label\s*$/m', $output);
    $this->assertMatchesRegularExpression('/^\s*taxonomy_term: views: ; patterns: \[TEST%; field: label\s*$/m', $output);
    $this->assertMatchesRegularExpression('/^\s*user: views: user_admin_people; patterns: %example%; field: mail\s*$/m', $output);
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
   * Saves values of 'testmode.settings'.
   *
   * @param array<string, mixed> $settings
   *   Values keyed by setting name.
   */
  protected function saveSettings(array $settings): void {
    $config = $this->config('testmode.settings');

    foreach ($settings as $key => $value) {
      $config->set($key, $value);
    }

    $config->save();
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
