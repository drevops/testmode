<?php

declare(strict_types=1);

namespace Drupal\testmode\Drush\Commands;

use Drupal\testmode\Testmode;
use Drush\Commands\AutowireTrait;
use Drush\Style\DrushStyle;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Base class for the commands that turn test mode on or off.
 */
abstract class ModeCommandBase extends Command {

  use AutowireTrait;

  /**
   * TRUE to turn test mode on, FALSE to turn it off.
   */
  protected const ENABLE = TRUE;

  public function __construct(
    protected Testmode $testmode,
  ) {
    parent::__construct();
  }

  /**
   * {@inheritdoc}
   */
  protected function execute(InputInterface $input, OutputInterface $output): int {
    $io = new DrushStyle($input, $output);
    $state = static::ENABLE ? 'enabled' : 'disabled';

    if ($this->testmode->isTestMode() === static::ENABLE) {
      $io->success(sprintf('Test mode is already %s.', $state));

      return self::SUCCESS;
    }

    // A direct write to the state key would leave cached views stale.
    $this->testmode->toggleTestMode(static::ENABLE);
    $io->success(sprintf('Test mode %s.', $state));

    return self::SUCCESS;
  }

}
