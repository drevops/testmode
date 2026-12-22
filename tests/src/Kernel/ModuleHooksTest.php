<?php

declare(strict_types=1);

namespace Drupal\Tests\testmode\Kernel;

use Drupal\Core\Extension\Requirement\RequirementSeverity;
use Drupal\Core\Messenger\MessengerInterface;
use Drupal\Tests\user\Traits\UserCreationTrait;
use Drupal\testmode\Hook\TestmodeHooks;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the page and lifecycle hooks of the Testmode module.
 *
 * @group Testmode
 */
#[Group('Testmode')]
#[RunTestsInSeparateProcesses]
class ModuleHooksTest extends TestmodeKernelTestBase {

  use UserCreationTrait;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $this->installEntitySchema('user');
    $this->installSchema('user', ['users_data']);
    $this->container->get('router.builder')->rebuild();
  }

  /**
   * Tests the warning that TestmodeHooks::pageBottom() shows.
   *
   * @param string[] $permissions
   *   The permissions of the current user.
   * @param bool $mode
   *   Whether test mode is enabled.
   * @param bool $expect_warning
   *   Whether the warning is expected.
   */
  #[DataProvider('dataProviderPageBottom')]
  public function testPageBottom(array $permissions, bool $mode, bool $expect_warning): void {
    $this->setUpCurrentUser([], $permissions);
    $this->testmode->toggleTestMode($mode);

    $page_bottom = [];
    $this->service(TestmodeHooks::class)->pageBottom($page_bottom);

    $this->assertSame([], $page_bottom);

    $warnings = array_map(strval(...), $this->container->get('messenger')->messagesByType(MessengerInterface::TYPE_WARNING));

    if (!$expect_warning) {
      $this->assertSame([], $warnings);

      return;
    }

    $this->assertCount(1, $warnings);
    $this->assertStringContainsString('Test mode is enabled.', $warnings[0]);
    $this->assertStringContainsString('/admin/config/development/testmode', $warnings[0]);
  }

  /**
   * Data provider for testPageBottom().
   *
   * @return array<string, array<int, mixed>>
   *   Test cases.
   */
  public static function dataProviderPageBottom(): array {
    return [
      'administrator, test mode' => [['administer site configuration'], TRUE, TRUE],
      'administrator, no test mode' => [['administer site configuration'], FALSE, FALSE],
      'other user, test mode' => [['access content'], TRUE, FALSE],
      'other user, no test mode' => [['access content'], FALSE, FALSE],
    ];
  }

  /**
   * Tests that the module registers a hook.
   *
   * @param string $hook
   *   The hook name.
   */
  #[DataProvider('dataProviderHookRegistered')]
  public function testHookRegistered(string $hook): void {
    $this->assertTrue($this->container->get('module_handler')->hasImplementations($hook, 'testmode'));
  }

  /**
   * Data provider for testHookRegistered().
   *
   * @return array<string, array<int, string>>
   *   Test cases.
   */
  public static function dataProviderHookRegistered(): array {
    return [
      'views_query_alter' => ['views_query_alter'],
      'query_testmode_filter_alter' => ['query_testmode_filter_alter'],
      'query_taxonomy_term_access_alter' => ['query_taxonomy_term_access_alter'],
      'page_bottom' => ['page_bottom'],
      'runtime_requirements' => ['runtime_requirements'],
    ];
  }

  /**
   * Tests the status report entry of the filters.
   *
   * @param array<int, array{0: string, 1: string}> $filters
   *   Filters to add, as [ID, field] pairs on users.
   * @param \Drupal\Core\Extension\Requirement\RequirementSeverity $severity
   *   The expected severity.
   * @param string $value
   *   The expected value.
   */
  #[DataProvider('dataProviderRuntimeRequirements')]
  public function testRuntimeRequirements(array $filters, RequirementSeverity $severity, string $value): void {
    foreach ($this->testmode->getFilters() as $filter) {
      $filter->delete();
    }

    foreach ($filters as [$id, $field]) {
      $this->saveFilter($id, 'user', [[$field, 'LIKE', ['%example%']]], ['label' => 'Label of ' . $id]);
    }

    $requirement = $this->service(TestmodeHooks::class)->runtimeRequirements()['testmode_filters'];

    $this->assertSame($severity, $requirement['severity']);
    $this->assertSame($value, (string) $requirement['value']);

    if ($filters !== [] && $severity !== RequirementSeverity::OK) {
      $this->assertStringContainsString('Label of ' . $filters[0][0], (string) $requirement['description']);
    }
  }

  /**
   * Data provider for testRuntimeRequirements().
   *
   * @return array<string, array<int, mixed>>
   *   Test cases.
   */
  public static function dataProviderRuntimeRequirements(): array {
    return [
      'no problems' => [[], RequirementSeverity::OK, 'No problems'],
      'filter with an error' => [[['broken', 'field_missing']], RequirementSeverity::Error, '1 filter has problems'],
    ];
  }

  /**
   * Tests that uninstalling the module clears the test mode flag.
   */
  public function testUninstallClearsTestMode(): void {
    $this->testmode->enableTestMode();
    $this->assertTrue($this->container->get('state')->get('testmode.enabled'));

    $this->container->get('module_installer')->uninstall(['testmode']);

    // The uninstall rebuilds the container, so the state service is read from
    // the new one.
    $this->assertNull(\Drupal::state()->get('testmode.enabled'));
  }

}
