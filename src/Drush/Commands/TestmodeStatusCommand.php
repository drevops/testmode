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
 * Reports whether test mode is on, with the global settings and the filters.
 */
#[AsCommand(name: self::NAME, description: 'Show whether test mode is on, with the views and patterns it filters by.')]
#[CLI\Formatter(returnType: PropertyList::class, defaultFormatter: 'table')]
#[CLI\FieldLabels(labels: [
  'mode' => 'Test mode',
  'search_api_max_items' => 'Search API items',
  'filters' => 'Filters',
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
   *   The mode, the Search API item limit and, under 'filters', the views,
   *   patterns, fields and settings of each filter, keyed by entity type ID.
   */
  protected function status(): PropertyList {
    $filters = [];
    foreach ($this->testmode->getFilters() as $entity_type_id => $filter) {
      $filters[$entity_type_id] = [
        'views' => $filter->getViews(),
        'patterns' => $filter->getPatterns(),
        'fields' => $filter->getFields(),
        'settings' => $filter->getSettings(),
      ];
    }

    $status = new PropertyList([
      'mode' => $this->testmode->isTestMode() ? 'enabled' : 'disabled',
      'search_api_max_items' => $this->testmode->getSearchApiMaxItems(),
      'filters' => $filters,
    ]);

    // Applies to the table, CSV and list formats only, so JSON and YAML keep
    // the lists.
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
   *   The filters as 1 line each, or any other value unchanged.
   */
  protected static function renderCell(mixed $key, mixed $value): mixed {
    return is_array($value) ? implode(PHP_EOL, array_map(self::renderFilter(...), array_keys($value), $value)) : $value;
  }

  /**
   * Renders a filter as text.
   *
   * @param int|string $entity_type_id
   *   The entity type ID of the filter.
   * @param array<string, mixed> $value
   *   The views, patterns, fields and settings of the filter.
   *
   * @return string
   *   The filter as '<id>: views: ...; patterns: ...; fields: ...', with
   *   'label' for no fields and the enabled settings at the end.
   */
  protected static function renderFilter(int|string $entity_type_id, array $value): string {
    $fields = $value['fields'] ?? [];
    $settings = array_keys(array_filter($value['settings'] ?? []));
    $line = sprintf('%s: views: %s; patterns: %s; fields: %s', $entity_type_id, implode(', ', $value['views'] ?? []), implode(', ', $value['patterns'] ?? []), $fields === [] ? 'label' : implode(', ', $fields));

    return $settings === [] ? $line : $line . '; ' . implode(', ', $settings);
  }

}
