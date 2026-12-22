<?php

declare(strict_types=1);

namespace Drupal\testmode\Hook;

use Drupal\Core\Extension\Requirement\RequirementSeverity;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Link;
use Drupal\Core\Messenger\MessengerInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\Url;
use Drupal\testmode\FilterChecker;
use Drupal\testmode\Testmode;

/**
 * Warns administrators that test mode is enabled or that filters have problems.
 */
class TestmodeHooks {

  use StringTranslationTrait;

  public function __construct(
    protected Testmode $testmode,
    protected AccountInterface $currentUser,
    protected MessengerInterface $messenger,
    protected FilterChecker $checker,
  ) {
  }

  /**
   * Implements hook_page_bottom().
   *
   * @param array<string, mixed> $page_bottom
   *   The render array of the page bottom region.
   */
  #[Hook('page_bottom')]
  public function pageBottom(array &$page_bottom): void {
    if (!$this->currentUser->hasPermission('administer site configuration') || !$this->testmode->isTestMode()) {
      return;
    }

    $link = Link::fromTextAndUrl($this->t('Testmode config page'), Url::fromRoute('testmode.admin_settings'))->toString();
    $this->messenger->addMessage($this->t('Test mode is enabled. Most likely your tests did not clear the test mode flag properly. Disable test mode at @link.', ['@link' => $link]), MessengerInterface::TYPE_WARNING);
  }

  /**
   * Implements hook_runtime_requirements().
   *
   * @return array<string, array<string, mixed>>
   *   The requirement of the Testmode filters.
   */
  #[Hook('runtime_requirements')]
  public function runtimeRequirements(): array {
    $problems = $this->checker->check();
    $requirement = [
      'title' => $this->t('Testmode filters'),
      'value' => $this->t('No problems'),
      'severity' => RequirementSeverity::OK,
    ];

    if ($problems === []) {
      return ['testmode_filters' => $requirement];
    }

    $has_error = FALSE;
    $labels = [];
    foreach ($problems as $id => $filter_problems) {
      $has_error = $has_error || in_array(FilterChecker::ERROR, array_column($filter_problems, 'severity'), TRUE);
      $labels[] = (string) ($this->testmode->getFilter((string) $id)?->label() ?? $id);
    }

    $requirement['value'] = $this->formatPlural(count($problems), '1 filter has problems', '@count filters have problems');
    $requirement['description'] = $this->t('Problems in: @filters. Run <code>drush testmode:check</code> or open the <a href=":url">Testmode settings</a> to see them.', [
      '@filters' => implode(', ', $labels),
      ':url' => Url::fromRoute('testmode.admin_settings')->toString(),
    ]);
    $requirement['severity'] = $has_error ? RequirementSeverity::Error : RequirementSeverity::Warning;

    return ['testmode_filters' => $requirement];
  }

}
