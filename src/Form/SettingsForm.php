<?php

declare(strict_types=1);

namespace Drupal\testmode\Form;

use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Config\TypedConfigManagerInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Form\ConfigFormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Url;
use Drupal\testmode\Testmode;

/**
 * Shows the general settings of test mode and the list of filters.
 */
class SettingsForm extends ConfigFormBase {

  public function __construct(
    ConfigFactoryInterface $config_factory,
    TypedConfigManagerInterface $typedConfigManager,
    protected Testmode $testmode,
    protected EntityTypeManagerInterface $entityTypeManager,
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
    $form['description'] = [
      '#markup' => $this->t('Test mode is used to alter existing site data so it does not interfere with tests. For example, a list of content would have only content items created during a test.'),
    ];

    $form['general'] = [
      '#type' => 'details',
      '#title' => $this->t('General'),
      '#open' => TRUE,
    ];

    $form['general']['mode'] = [
      '#type' => 'radios',
      '#title' => $this->t('Test mode'),
      '#description' => $this->t('Enable test mode when debugging tests.'),
      '#options' => [1 => $this->t('Enabled'), 0 => $this->t('Disabled')],
      '#default_value' => $this->testmode->isTestMode() ? 1 : 0,
    ];

    $form['general']['search_api_max_items'] = [
      '#type' => 'number',
      '#title' => $this->t('Maximum matching items for Search API views'),
      '#description' => $this->t('Search API cannot match the patterns, so Testmode finds the items that match them in the database and limits the search to the IDs of those items. The search still runs in Search API, with its keywords, filters and sorting. Testmode uses at most this many IDs, starting from the highest, which belong to the newest items. Applies to every filter.'),
      '#min' => 1,
      '#required' => TRUE,
      '#default_value' => $this->testmode->getSearchApiMaxItems(),
    ];

    $form = parent::buildForm($form, $form_state);

    $form['filters'] = [
      '#type' => 'details',
      '#title' => $this->t('Filters'),
      '#description' => $this->t('Each filter lists the views of 1 entity type to apply the filtering to, with the patterns that test content matches. Test mode filters only the views that a filter lists.'),
      '#open' => TRUE,
      '#weight' => 100,
    ];

    $form['filters']['add'] = [
      '#type' => 'link',
      '#title' => $this->t('Add filter'),
      '#url' => Url::fromRoute('entity.testmode_filter.add_page'),
      '#attributes' => ['class' => ['button', 'button--small']],
    ];

    $form['filters']['list'] = $this->entityTypeManager->getListBuilder('testmode_filter')->render();

    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    parent::submitForm($form, $form_state);

    $this->testmode->setSearchApiMaxItems((int) ($form_state->getValue('search_api_max_items') ?? $this->testmode->getSearchApiMaxItems()));
    $this->testmode->toggleTestMode((bool) $form_state->getValue('mode'));
  }

}
