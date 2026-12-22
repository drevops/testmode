<?php

declare(strict_types=1);

namespace Drupal\Tests\testmode\Kernel;

use Drupal\Core\Cache\Cache;
use Drupal\Core\Cache\CacheBackendInterface;
use Drupal\KernelTests\KernelTestBase;
use Drupal\Tests\testmode\Traits\TestmodeFilterTrait;
use Drupal\testmode\Testmode;

/**
 * Base class for Testmode kernel tests.
 */
abstract class TestmodeKernelTestBase extends KernelTestBase {

  use TestmodeFilterTrait;

  /**
   * {@inheritdoc}
   *
   * @var string[]
   */
  protected static $modules = ['system', 'user', 'testmode'];

  /**
   * The Testmode service of the current container.
   */
  protected Testmode $testmode;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $this->installConfig(['testmode']);

    $this->testmode = $this->service(Testmode::class);
  }

  /**
   * Gets a service registered under its class name.
   *
   * @param class-string<T> $class
   *   The class of the service.
   *
   * @return T
   *   The service.
   *
   * @template T of object
   */
  protected function service(string $class): object {
    $service = $this->container->get($class);

    if (!$service instanceof $class) {
      throw new \UnexpectedValueException(sprintf('The service "%s" is not an instance of its class.', $class));
    }

    return $service;
  }

  /**
   * Caches an entry tagged with the views cache tag.
   *
   * @return \Drupal\Core\Cache\CacheBackendInterface
   *   The cache backend that holds the 'testmode_probe' entry.
   */
  protected function setViewsCacheProbe(): CacheBackendInterface {
    $cache = $this->container->get('cache.default');
    $cache->set('testmode_probe', TRUE, Cache::PERMANENT, [Testmode::CACHE_VIEWS]);

    return $cache;
  }

}
