<?php

declare(strict_types=1);

namespace Drupal\testmode\Drush\Commands;

use Consolidation\OutputFormatters\FormatterManager;
use Consolidation\OutputFormatters\StructuredData\PropertyList;
use Drupal\testmode\Testmode;
use Drush\Attributes as CLI;
use Drush\Commands\AutowireTrait;
use Drush\Formatters\FormatterTrait;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Reports whether test mode is on, with the configured views and patterns.
 */
#[AsCommand(name: self::NAME, description: 'Show whether test mode is on, with the views and patterns it filters by.')]
#[CLI\Formatter(returnType: PropertyList::class, defaultFormatter: 'table')]
#[CLI\FieldLabels(labels: [
  'mode' => 'Test mode',
  'views_node' => 'Node views',
  'views_term' => 'Term views',
  'list_term' => 'Terms overview',
  'views_user' => 'User views',
  'pattern_node' => 'Node title patterns',
  'pattern_term' => 'Term name patterns',
  'pattern_user' => 'User mail patterns',
])]
final class TestmodeStatusCommand extends Command {

  use AutowireTrait;
  use FormatterTrait;

  public const string NAME = 'testmode:status';

  public function __construct(
    protected Testmode $testmode,
    protected FormatterManager $formatterManager,
  ) {
    parent::__construct();
  }

  /**
   * {@inheritdoc}
   */
  protected function configure(): void {
    $this
      ->addUsage(self::NAME . ' --format=json')
      ->addUsage(self::NAME . ' --field=mode');
  }

  /**
   * {@inheritdoc}
   */
  protected function execute(InputInterface $input, OutputInterface $output): int {
    $this->writeFormattedOutput($input, $output, $this->status());

    return self::SUCCESS;
  }

  /**
   * Builds the status of test mode.
   *
   * @return \Consolidation\OutputFormatters\StructuredData\PropertyList
   *   The mode, the list settings and the patterns.
   */
  protected function status(): PropertyList {
    $status = new PropertyList([
      'mode' => $this->testmode->isTestMode() ? 'enabled' : 'disabled',
      'views_node' => $this->testmode->getNodeViews(),
      'views_term' => $this->testmode->getTermViews(),
      'list_term' => $this->testmode->getListTerm(),
      'views_user' => $this->testmode->getUserViews(),
      'pattern_node' => $this->testmode->getNodePatterns(),
      'pattern_term' => $this->testmode->getTermPatterns(),
      'pattern_user' => $this->testmode->getUserPatterns(),
    ]);

    // Applies to the table, CSV and list formats only, so JSON and YAML keep
    // the lists and the boolean.
    $status->addRendererFunction(self::renderCell(...));

    return $status;
  }

  /**
   * Renders a status value as text.
   *
   * @param mixed $key
   *   The field name.
   * @param mixed $value
   *   The value.
   *
   * @return mixed
   *   A list as comma-separated values, a boolean as 'yes' or 'no', or any
   *   other value unchanged.
   */
  protected static function renderCell(mixed $key, mixed $value): mixed {
    return match (TRUE) {
      is_array($value) => implode(', ', $value),
      is_bool($value) => $value ? 'yes' : 'no',
      default => $value,
    };
  }

}
