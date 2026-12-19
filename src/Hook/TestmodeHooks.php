<?php

declare(strict_types=1);

namespace Drupal\testmode\Hook;

use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Link;
use Drupal\Core\Messenger\MessengerInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\Url;
use Drupal\testmode\Testmode;

/**
 * Warns administrators that test mode is enabled.
 */
class TestmodeHooks {

  use StringTranslationTrait;

  public function __construct(
    protected Testmode $testmode,
    protected AccountInterface $currentUser,
    protected MessengerInterface $messenger,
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

}
