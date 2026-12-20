<?php

declare(strict_types=1);

namespace Drupal\testmode\Drush\Commands;

use Symfony\Component\Console\Attribute\AsCommand;

/**
 * Turns test mode on.
 */
#[AsCommand(name: self::NAME, description: 'Turn test mode on.')]
final class TestmodeEnableCommand extends ModeCommandBase {

  public const NAME = 'testmode:enable';

  /**
   * {@inheritdoc}
   */
  protected const ENABLE = TRUE;

}
