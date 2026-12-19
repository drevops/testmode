<?php

declare(strict_types=1);

namespace Drupal\Tests\testmode\Kernel;

use Drupal\KernelTests\KernelTestBase;
use Drupal\testmode\Testmode;

/**
 * Base class for Testmode kernel tests.
 */
abstract class TestmodeKernelTestBase extends KernelTestBase {

  /**
   * {@inheritdoc}
   *
   * @var string[]
   */
  protected static $modules = ['system', 'user', 'testmode'];

  /**
   * The Testmode instance bound to the current container.
   */
  protected Testmode $testmode;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $this->installConfig(['testmode']);

    $this->resetTestmode();
  }

  /**
   * Drops the Testmode singleton and binds a new one to the container.
   *
   * The singleton keeps the config factory and state services it was built
   * with, so it is rebuilt after the container changes.
   */
  protected function resetTestmode(): void {
    $property = new \ReflectionProperty(Testmode::class, 'instance');
    $property->setValue(NULL, NULL);

    $this->testmode = Testmode::getInstance();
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

}
