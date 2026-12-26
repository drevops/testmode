<?php

declare(strict_types=1);

namespace Drupal\testmode\Form;

use Drupal\Component\Utility\Html;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Config\TypedConfigManagerInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Form\ConfigFormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Render\Markup;
use Drupal\testmode\ConfigOverride;
use Drupal\testmode\FilterChecker;
use Drupal\testmode\Testmode;
use Drupal\testmode\TestmodeFilterInterface;

/**
 * Shows the general settings of test mode and the list of filters.
 */
class SettingsForm extends ConfigFormBase {

  public function __construct(
    ConfigFactoryInterface $config_factory,
    TypedConfigManagerInterface $typedConfigManager,
    protected Testmode $testmode,
    protected EntityTypeManagerInterface $entityTypeManager,
    protected FilterChecker $checker,
    protected ConfigOverride $configOverride,
  ) {
    parent::__construct($config_factory, $typedConfigManager);
  }

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return 'testmode_config_form';
  }

  /**
   * {@inheritdoc}
   */
  protected function getEditableConfigNames(): array {
    // Config is managed by the Testmode class.
    return [];
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state): array {
    $form['drift'] = $this->buildDrift();

    $form['general'] = [
      '#type' => 'details',
      '#title' => $this->t('General'),
      '#open' => TRUE,
    ];

    $form['general']['mode'] = [
      '#type' => 'radios',
      '#title' => $this->t('Test mode'),
      '#description' => $this->t('Filters apply only while test mode is enabled. Enable it to debug a test by hand.'),
      '#options' => [1 => $this->t('Enabled'), 0 => $this->t('Disabled')],
      '#default_value' => $this->testmode->isTestMode() ? 1 : 0,
    ];

    $form['general']['search_api_max_items'] = [
      '#type' => 'number',
      '#title' => $this->t('Maximum matching items for Search API views'),
      '#description' => $this->t("Search API can't match patterns, so Testmode finds the matching items in the database and limits the search to their IDs. It keeps at most this many IDs per entity type, starting with the newest items."),
      '#min' => 1,
      '#required' => TRUE,
      '#default_value' => $this->testmode->getStoredSearchApiMaxItems(),
    ];

    if ($this->configFactory()->get('testmode.settings')->hasOverrides('search_api_max_items')) {
      $form['general']['search_api_max_items']['#description'] = $this->t('@description A configuration override sets the limit to @limit, so the value saved here has no effect while the override is in place.', [
        '@description' => $form['general']['search_api_max_items']['#description'],
        '@limit' => $this->testmode->getSearchApiMaxItems(),
      ]);
    }

    $form['config_overrides'] = $this->buildConfigOverrides();

    $form = parent::buildForm($form, $form_state);

    $form['filters'] = [
      '#type' => 'container',
      '#weight' => 100,
    ];

    $form['filters']['title'] = [
      '#type' => 'html_tag',
      '#tag' => 'h2',
      '#value' => $this->t('Filters'),
    ];

    $form['filters']['description'] = [
      '#markup' => '<p>' . $this->t('A filter keeps the items of 1 entity type that match <strong>all</strong> of its conditions, in the listings it applies to. When several filters apply to a listing, an item stays if it matches <strong>any</strong> of them. A listing that no filter applies to shows every item.') . '</p>',
    ];

    $form['filters']['list'] = $this->entityTypeManager->getListBuilder('testmode_filter')->render();

    return $form;
  }

  /**
   * Builds the warning about filters with problems.
   *
   * @return array<string, mixed>
   *   A status messages element, or an empty array when no enabled filter has
   *   problems.
   */
  protected function buildDrift(): array {
    $problems = $this->checker->check();

    if ($problems === []) {
      return [];
    }

    $links = [];
    $has_error = FALSE;
    foreach ($problems as $id => $filter_problems) {
      $filter = $this->testmode->getFilter((string) $id);
      $links[] = $filter instanceof TestmodeFilterInterface ? (string) $filter->toLink(NULL, 'edit-form')->toString() : Html::escape((string) $id);
      $has_error = $has_error || in_array(FilterChecker::ERROR, array_column($filter_problems, 'severity'), TRUE);
    }

    $message = $this->formatPlural(
      count($problems),
      'The drift check found problems in 1 filter: @filters. The <em>Status</em> column of the <em>Filters</em> table lists them, and <code>drush testmode:check</code> fails until they are fixed.',
      'The drift check found problems in @count filters: @filters. The <em>Status</em> column of the <em>Filters</em> table lists them, and <code>drush testmode:check</code> fails until they are fixed.',
      ['@filters' => Markup::create(implode(', ', $links))],
    );

    return [
      '#theme' => 'status_messages',
      '#message_list' => [$has_error ? 'error' : 'warning' => [$message]],
      '#status_headings' => [
        'error' => $this->t('Error message'),
        'warning' => $this->t('Warning message'),
      ],
      '#weight' => -100,
    ];
  }

  /**
   * Builds the read-only list of the config overrides that apply.
   *
   * @return array<string, mixed>
   *   A details element with a table of the overridden values, or an empty
   *   array when test mode is off or no override is declared.
   */
  protected function buildConfigOverrides(): array {
    $values = $this->configOverride->getOverriddenValues();

    if ($values === [] || !$this->testmode->isTestMode()) {
      return [];
    }

    $rows = array_map(static fn(array $value): array => [$value['config'], $value['key'], (string) json_encode($value['value'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION | JSON_INVALID_UTF8_SUBSTITUTE)], $values);

    return [
      '#type' => 'details',
      '#title' => $this->t('Config overrides'),
      '#description' => $this->t('Test mode overrides these values. To change them, edit <code>@setting</code> in <code>settings.php</code>.', ['@setting' => sprintf("\$settings['%s']", ConfigOverride::SETTINGS_KEY)]),
      '#open' => TRUE,
      'table' => [
        '#type' => 'table',
        '#header' => [$this->t('Config'), $this->t('Key'), $this->t('Value')],
        '#rows' => $rows,
      ],
    ];
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    parent::submitForm($form, $form_state);

    $this->testmode->setSearchApiMaxItems((int) ($form_state->getValue('search_api_max_items') ?? $this->testmode->getStoredSearchApiMaxItems()));
    $this->testmode->toggleTestMode((bool) $form_state->getValue('mode'));
  }

}
