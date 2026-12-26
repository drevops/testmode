<?php

declare(strict_types=1);

namespace Drupal\Tests\testmode\Kernel;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Cache\Cache;
use Drupal\Core\Cache\CacheTagsChecksumInterface;
use Drupal\Core\Cache\DatabaseBackend;
use Drupal\Core\Cache\DatabaseCacheTagsChecksum;
use Drupal\Core\Database\Connection;
use Drupal\Core\PageCache\ResponsePolicy\KillSwitch;
use Drupal\Core\PageCache\ResponsePolicyInterface;
use Drupal\search_api\IndexInterface;
use Drupal\search_api\Plugin\views\query\SearchApiQuery;
use Drupal\testmode\ConfigOverride;
use Drupal\testmode\Hook\TestmodeViewsHooks;
use Drupal\testmode\ModeCacheGuard;
use Drupal\testmode\Testmode;
use Drupal\views\ViewExecutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Tests that a mode change invalidates the output of requests still open.
 *
 * @group Testmode
 */
#[Group('Testmode')]
#[RunTestsInSeparateProcesses]
class ModeCacheGuardTest extends TestmodeKernelTestBase {

  /**
   * Tests an entry that is written after another request changed the mode.
   *
   * @param bool $enable
   *   Whether the other request enables test mode.
   * @param string $tag
   *   The cache tag of the entry.
   */
  #[DataProvider('dataProviderChangeBeforeWrite')]
  public function testChangeBeforeWrite(bool $enable, string $tag): void {
    $this->testmode->toggleTestMode(!$enable);

    $this->assertTrue($this->service(ModeCacheGuard::class)->protect());

    $this->changeModeInOtherRequest($enable);

    $this->backend($this->service(CacheTagsChecksumInterface::class))->set('page', TRUE, Cache::PERMANENT, [$tag]);

    $this->assertFalse($this->backend(new DatabaseCacheTagsChecksum($this->service(Connection::class)))->get('page'), 'A new request does not read the entry.');
  }

  /**
   * Data provider for testChangeBeforeWrite().
   *
   * @return array<string, array<int, bool|string>>
   *   Test cases.
   */
  public static function dataProviderChangeBeforeWrite(): array {
    return [
      'enable, views' => [TRUE, Testmode::CACHE_VIEWS],
      'disable, views' => [FALSE, Testmode::CACHE_VIEWS],
      'enable, config' => [TRUE, Testmode::CACHE_CONFIG],
      'disable, config' => [FALSE, Testmode::CACHE_CONFIG],
    ];
  }

  /**
   * Tests that an entry stays valid when the mode does not change.
   */
  public function testNoChange(): void {
    $this->testmode->enableTestMode();

    $this->assertTrue($this->service(ModeCacheGuard::class)->protect());
    $this->assertNull($this->pageCachePolicy());

    $this->backend($this->service(CacheTagsChecksumInterface::class))->set('page', TRUE, Cache::PERMANENT, [Testmode::CACHE_VIEWS]);

    $this->assertNotFalse($this->backend(new DatabaseCacheTagsChecksum($this->service(Connection::class)))->get('page'));
  }

  /**
   * Tests a view and config built with a mode that is no longer stored.
   *
   * @param bool $enable
   *   Whether the other request enables test mode.
   */
  #[DataProvider('dataProviderOutdatedMode')]
  public function testOutdatedMode(bool $enable): void {
    $this->setSetting(ConfigOverride::SETTINGS_KEY, ['system.site' => ['mail' => 'qa@example.com']]);
    $this->testmode->toggleTestMode(!$enable);
    $this->assertSame(Cache::PERMANENT, $this->service(ConfigOverride::class)->getCacheableMetadata('system.site')->getCacheMaxAge());
    $this->assertArrayNotHasKey('max-age', $this->alterView());
    $this->assertNull($this->pageCachePolicy());

    $this->changeModeInOtherRequest($enable);

    $this->assertSame(0, $this->service(ConfigOverride::class)->getCacheableMetadata('system.site')->getCacheMaxAge());
    $this->assertSame(Cache::PERMANENT, $this->service(ConfigOverride::class)->getCacheableMetadata('system.performance')->getCacheMaxAge());
    $this->assertSame(0, $this->alterView()['max-age'] ?? NULL);
    $this->assertSame(ResponsePolicyInterface::DENY, $this->pageCachePolicy());
  }

  /**
   * Data provider for testOutdatedMode().
   *
   * @return array<string, array<int, bool>>
   *   Test cases.
   */
  public static function dataProviderOutdatedMode(): array {
    return [
      'enable' => [TRUE],
      'disable' => [FALSE],
    ];
  }

  /**
   * Changes the mode as another request does.
   *
   * The state and checksum services of this request keep what they loaded.
   *
   * @param bool $enable
   *   Whether to enable test mode.
   */
  protected function changeModeInOtherRequest(bool $enable): void {
    $this->container->get('keyvalue')->get('state')->set(Testmode::STATE_ENABLED, $enable);
    (new DatabaseCacheTagsChecksum($this->service(Connection::class)))->invalidateTags([Testmode::CACHE_VIEWS, Testmode::CACHE_CONFIG]);
  }

  /**
   * Runs the query alter hook on a view.
   *
   * @return array<string, mixed>
   *   The cacheability metadata of the view.
   */
  protected function alterView(): array {
    $view = $this->createMock(ViewExecutable::class);
    $view->method('id')->willReturn('other_view');
    $view->element = [];

    $index = $this->createMock(IndexInterface::class);
    $index->method('getDatasourceIds')->willReturn([]);

    $query = $this->createMock(SearchApiQuery::class);
    $query->method('getIndex')->willReturn($index);

    $this->service(TestmodeViewsHooks::class)->viewsQueryAlter($view, $query);

    return $view->element['#cache'];
  }

  /**
   * Gets the page cache policy of the current response.
   *
   * @return string|null
   *   ResponsePolicyInterface::DENY when the page caches skip the response.
   */
  protected function pageCachePolicy(): ?string {
    return $this->service(KillSwitch::class)->check(new Response(), new Request());
  }

  /**
   * Creates a database cache backend.
   *
   * @param \Drupal\Core\Cache\CacheTagsChecksumInterface $checksum
   *   The checksum service of the request that uses the backend.
   *
   * @return \Drupal\Core\Cache\DatabaseBackend
   *   The backend.
   */
  protected function backend(CacheTagsChecksumInterface $checksum): DatabaseBackend {
    return new DatabaseBackend($this->service(Connection::class), $checksum, 'testmode_probe', $this->container->get('serialization.phpserialize'), $this->service(TimeInterface::class));
  }

}
