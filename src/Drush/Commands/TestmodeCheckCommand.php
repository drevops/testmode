<?php

declare(strict_types=1);

namespace Drupal\testmode\Drush\Commands;

use Drupal\testmode\FilterChecker;
use Drupal\testmode\Testmode;
use Drupal\testmode\TestmodeFilterInterface;
use Drush\Commands\AutowireTrait;
use Drush\Style\DrushStyle;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Lists the problems of the enabled filters and fails when there are any.
 */
#[AsCommand(name: self::NAME, description: 'Check the enabled Testmode filters for fields, bundles and views that do not exist.')]
final class TestmodeCheckCommand extends Command {

  use AutowireTrait;

  public const string NAME = 'testmode:check';

  public function __construct(
    protected FilterChecker $checker,
    protected Testmode $testmode,
  ) {
    parent::__construct();
  }

  /**
   * {@inheritdoc}
   */
  protected function execute(InputInterface $input, OutputInterface $output): int {
    $io = new DrushStyle($input, $output);
    $problems = $this->checker->check();
    $enabled = count(array_filter($this->testmode->getFilters(), static fn(TestmodeFilterInterface $filter): bool => $filter->status()));

    if ($problems === []) {
      $io->success(sprintf('%d enabled filters, no problems.', $enabled));

      return self::SUCCESS;
    }

    $errors = 0;
    foreach ($problems as $id => $filter_problems) {
      $label = (string) ($this->testmode->getFilter((string) $id)?->label() ?? $id);
      $has_error = FALSE;

      foreach ($filter_problems as $problem) {
        $line = sprintf('%s (%s): %s', $label, $id, $problem['message']);
        $problem['severity'] === FilterChecker::ERROR ? $io->error($line) : $io->warning($line);
        $has_error = $has_error || $problem['severity'] === FilterChecker::ERROR;
      }

      $errors += $has_error ? 1 : 0;
    }

    $summary = sprintf('%d of %d enabled filters have problems.', count($problems), $enabled);
    if ($errors > 0) {
      $summary .= sprintf(' %d of them %s no items until you fix %s.', $errors, $errors === 1 ? 'matches' : 'match', $errors === 1 ? 'it' : 'them');
    }

    $io->error($summary);

    return self::FAILURE;
  }

}
