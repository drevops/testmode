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
 * Reports whether test mode is on, with the views and patterns of each type.
 */
#[AsCommand(name: self::NAME, description: 'Show whether test mode is on, with the views and patterns it filters by.')]
#[CLI\Formatter(returnType: PropertyList::class, defaultFormatter: 'table')]
#[CLI\FieldLabels(labels: [
  'mode' => 'Test mode',
  'list_term' => 'Terms overview',
  'entity_types' => 'Entity types',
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
   *   The mode, the terms overview flag and, under 'entity_types', the views,
   *   patterns and field of each entity type, keyed by entity type ID.
   */
  protected function status(): PropertyList {
    $data = [
      'mode' => $this->testmode->isTestMode() ? 'enabled' : 'disabled',
      'list_term' => $this->testmode->getListTerm(),
    ];

    $data['entity_types'] = [];
    foreach ($this->testmode->getEntityTypeIds() as $entity_type_id) {
      $data['entity_types'][$entity_type_id] = [
        'views' => $this->testmode->getViews($entity_type_id),
        'patterns' => $this->testmode->getPatterns($entity_type_id),
        'field' => $this->testmode->getField($entity_type_id),
      ];
    }

    $status = new PropertyList($data);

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
   *   The entity types as 1 line each, a boolean as 'yes' or 'no', or any
   *   other value unchanged.
   */
  protected static function renderCell(mixed $key, mixed $value): mixed {
    return match (TRUE) {
      is_array($value) => implode(PHP_EOL, array_map(self::renderEntityType(...), array_keys($value), $value)),
      is_bool($value) => $value ? 'yes' : 'no',
      default => $value,
    };
  }

  /**
   * Renders the settings of an entity type as text.
   *
   * @param int|string $entity_type_id
   *   The entity type ID.
   * @param array<string, mixed> $value
   *   The views, patterns and field of the entity type.
   *
   * @return string
   *   The settings as '<id>: views: ...; patterns: ...; field: ...', with
   *   'label' for an empty field.
   */
  protected static function renderEntityType(int|string $entity_type_id, array $value): string {
    $field = $value['field'] ?? '';

    return sprintf('%s: views: %s; patterns: %s; field: %s', $entity_type_id, implode(', ', $value['views'] ?? []), implode(', ', $value['patterns'] ?? []), $field === '' ? 'label' : $field);
  }

}
