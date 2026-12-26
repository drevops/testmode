<?php

declare(strict_types=1);

namespace Drupal\testmode;

use Drupal\Core\Cache\CacheTagsChecksumInterface;
use Drupal\Core\KeyValueStore\KeyValueFactoryInterface;
use Drupal\Core\PageCache\ResponsePolicy\KillSwitch;
use Drupal\Core\State\StateInterface;

/**
 * Keeps output built in one test mode out of the caches of the other.
 *
 * ConfigOverride uses this service, so it must not depend on the config
 * factory, even indirectly.
 */
class ModeCacheGuard {

  public function __construct(
    protected StateInterface $state,
    protected KeyValueFactoryInterface $keyValueFactory,
    protected CacheTagsChecksumInterface $checksum,
    protected KillSwitch $pageCacheKillSwitch,
  ) {
  }

  /**
   * Ties the output of the request to the current test mode.
   *
   * A cache entry is valid while its tag counts equal the stored counts. The
   * counts are read when the entry is written, unless the request has them
   * already. Reading them here makes a later mode change invalidate the entry,
   * even when the change comes before the write.
   *
   * @return bool
   *   TRUE when the output can be cached. FALSE when the request holds a mode
   *   that is no longer stored; the page caches then skip the response, and
   *   the caller must set a max-age of 0.
   */
  public function protect(): bool {
    $this->checksum->getCurrentChecksum([Testmode::CACHE_VIEWS, Testmode::CACHE_CONFIG]);

    // The state service keeps the values that it loaded at the start of the
    // request. The stored flag must be read after the counts, so a change
    // between the 2 reads also invalidates the entry.
    $stored = (bool) $this->keyValueFactory->get('state')->get(Testmode::STATE_ENABLED);

    if ($stored === (bool) $this->state->get(Testmode::STATE_ENABLED)) {
      return TRUE;
    }

    $this->pageCacheKillSwitch->trigger();

    return FALSE;
  }

}
