<?php

declare(strict_types=1);

namespace Drupal\testmode\Drush\Commands;

use Drush\Commands\AutowireTrait;
use Symfony\Component\Console\Attribute\AsCommand;

/**
 * Turns test mode on.
 */
#[AsCommand(name: self::NAME, description: 'Turn test mode on.')]
final class TestmodeEnableCommand extends ModeCommandBase {

  // Used here, not in the base class: before Drush 13.7.7 the trait's
  // create() calls 'new self', which binds to the class that uses it.
  use AutowireTrait;

  public const string NAME = 'testmode:enable';

  /**
   * {@inheritdoc}
   */
  protected const bool ENABLE = TRUE;

}
