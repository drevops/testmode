<?php

declare(strict_types=1);

namespace Drupal\testmode\Drush\Commands;

use Symfony\Component\Console\Attribute\AsCommand;

/**
 * Turns test mode off.
 */
#[AsCommand(name: self::NAME, description: 'Turn test mode off.')]
final class TestmodeDisableCommand extends ModeCommandBase {

  public const NAME = 'testmode:disable';

  /**
   * {@inheritdoc}
   */
  protected const ENABLE = FALSE;

}
