<?php

declare(strict_types=1);

namespace Drupal\Tests\testmode\Functional;

use Drupal\Tests\views\Functional\ViewTestBase;
use Drupal\testmode\Testmode;
use Drupal\views\Tests\ViewTestData;

/**
 * Base class for all Testmode Views tests.
 */
abstract class TestmodeFunctionalTestBase extends ViewTestBase {

  /**
   * {@inheritdoc}
   */
  protected $defaultTheme = 'stark';

  /**
   * {@inheritdoc}
   *
   * @var string[]
   */
  protected static $modules = ['testmode', 'testmode_test'];

  /**
   * Instance of the Testmode class.
   *
   * @var \Drupal\testmode\Testmode
   */
  protected $testmode;

  /**
   * {@inheritdoc}
   */
  protected function setUp($import_test_views = TRUE, $modules = ['views_test_config']): void {
    parent::setUp($import_test_views);

    if ($import_test_views) {
      $this->drupalCreateContentType(['type' => 'article']);

      ViewTestData::createTestViews(static::class, ['testmode_test']);
    }

    $this->testmode = Testmode::getInstance();
  }

  /**
   * Helper to login as Admin user.
   */
  protected function drupalLoginAdmin(): void {
    $user = $this->createUser([], NULL, TRUE);
    $this->drupalLogin($user);
  }

  /**
   * Helper to create nodes.
   */
  protected function createNodes(int $count = 0): void {
    for ($i = 0; $i < $count + 2; $i++) {
      $this->drupalCreateNode([
        'type' => 'article',
        'title' => sprintf('Article %s %s', $i + 1, $this->randomMachineName()),
      ]);
    }

    $this->drupalCreateNode([
      'type' => 'article',
      'title' => sprintf('[TEST] Article %s %s', $i - $count + 1, $this->randomMachineName()),
    ]);
    $this->drupalCreateNode([
      'type' => 'article',
      'title' => sprintf('[TEST] Article %s %s', $i - $count + 2, $this->randomMachineName()),
    ]);
    $this->drupalCreateNode([
      'type' => 'article',
      'title' => sprintf('[OTHERTEST] Article %s %s', $i - $count + 3, $this->randomMachineName()),
    ]);
    $this->drupalCreateNode([
      'type' => 'article',
      'title' => sprintf('[OTHERTEST] Article %s %s', $i - $count + 4, $this->randomMachineName()),
    ]);
  }

  /**
   * Checks that current response header contains a value.
   */
  public function responseHeaderContains(string $name, string $value): void {
    // @phpstan-ignore-next-line
    $actual = $this->session->getResponseHeader($name);
    $message = sprintf('Current response header "%s" contains "%s", but "%s" expected.', $name, $actual, $value);

    $this->assertContains($value, $actual, $message);
  }

}
