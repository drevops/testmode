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
#[AsCommand(name: self::NAME, description: 'Show whether test mode is on, with the filters and their views and conditions.')]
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
   *   The mode, the Search API item limit and, under 'filters', the label,
   *   entity type, status, listings and conditions of each filter, keyed by
   *   filter ID.
   */
  protected function status(): PropertyList {
    $filters = [];
    foreach ($this->testmode->getFilters() as $id => $filter) {
      $filters[$id] = [
        'label' => (string) $filter->label(),
        'entity_type' => $filter->getTargetEntityTypeId(),
        'status' => $filter->status() ? 'enabled' : 'disabled',
        'include' => $filter->getInclude(),
        'exclude' => $filter->getExclude(),
        'terms_overview' => $filter->includesTermsOverview(),
        'conditions' => $filter->getConditions(),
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
   * @param int|string $id
   *   The filter ID.
   * @param array<string, mixed> $value
   *   The filter values from status().
   *
   * @return string
   *   The filter as '<id> (<entity type>, <status>): views: ...; conditions:
   *   ...', with 'except' entries and the terms overview page when set.
   */
  protected static function renderFilter(int|string $id, array $value): string {
    $views = implode(', ', $value['include'] ?? []);
    if (($value['exclude'] ?? []) !== []) {
      $views .= ' except ' . implode(', ', $value['exclude']);
    }
    if (!empty($value['terms_overview'])) {
      $views .= ($views === '' ? '' : ', ') . 'terms overview';
    }

    $conditions = array_map(static fn(array $condition): string => sprintf('%s %s %s', $condition['field'], $condition['operator'], implode('|', $condition['values'])), $value['conditions'] ?? []);

    return sprintf('%s (%s, %s): views: %s; conditions: %s', $id, $value['entity_type'] ?? '', $value['status'] ?? '', $views === '' ? 'none' : $views, $conditions === [] ? 'none' : implode(' AND ', $conditions));
  }

}
