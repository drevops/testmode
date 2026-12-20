<?php

declare(strict_types=1);

namespace Drupal\Tests\testmode\Kernel;

use Drupal\Core\Database\Query\ConditionInterface;
use Drupal\Core\Database\Query\SelectInterface;
use Drupal\testmode\PatternFilter;
use Drupal\user\Entity\User;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the PatternFilter service.
 *
 * @group Testmode
 */
#[Group('Testmode')]
#[RunTestsInSeparateProcesses]
class PatternFilterTest extends TestmodeKernelTestBase {

  /**
   * The pattern filter.
   */
  protected PatternFilter $patternFilter;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $this->installEntitySchema('user');

    foreach (['qa1@example.com', 'editor@site.test', 'QA2@EXAMPLE.COM'] as $mail) {
      User::create(['name' => $mail, 'mail' => $mail, 'status' => 1])->save();
    }

    $this->patternFilter = $this->service(PatternFilter::class);
  }

  /**
   * Tests which list filters a view.
   *
   * @param bool $mode
   *   Whether test mode is enabled.
   * @param string[] $user_patterns
   *   The user patterns to configure.
   * @param string $view_id
   *   The view to look up.
   * @param string|null $expected
   *   The expected type.
   */
  #[DataProvider('dataProviderViewType')]
  public function testViewType(bool $mode, array $user_patterns, string $view_id, ?string $expected): void {
    $this->testmode->setNodeViews(['node_view', 'shared_view']);
    $this->testmode->setTermViews(['term_view']);
    $this->testmode->setUserViews(['user_view', 'shared_view']);
    $this->testmode->setUserPatterns($user_patterns);
    $this->testmode->toggleTestMode($mode);

    $this->assertSame($expected, $this->patternFilter->viewType($view_id));
  }

  /**
   * Data provider for testViewType().
   *
   * @return array<string, array<int, mixed>>
   *   Test cases.
   */
  public static function dataProviderViewType(): array {
    return [
      'node view' => [TRUE, ['%'], 'node_view', 'node'],
      'term view' => [TRUE, ['%'], 'term_view', 'term'],
      'user view' => [TRUE, ['%'], 'user_view', 'user'],
      'view in 2 lists' => [TRUE, ['%'], 'shared_view', 'node'],
      'list without patterns' => [TRUE, [], 'user_view', NULL],
      'view in no list' => [TRUE, ['%'], 'other_view', NULL],
      'no test mode' => [FALSE, ['%'], 'node_view', NULL],
    ];
  }

  /**
   * Tests the condition added to a select query.
   *
   * @param string[] $aliases
   *   Aliases under which the 'users_field_data' table is joined to the
   *   'users' base table.
   * @param string[] $patterns
   *   The user patterns to configure.
   * @param string|null $expected_column
   *   The expected column of the condition, NULL when no condition is added.
   * @param string[] $expected_uids
   *   The expected user IDs of the query result.
   */
  #[DataProvider('dataProviderAddCondition')]
  public function testAddCondition(array $aliases, array $patterns, ?string $expected_column, array $expected_uids): void {
    $this->testmode->setUserPatterns($patterns);

    $query = $this->container->get('database')->select('users', 'base');
    $query->addField('base', 'uid', 'value');
    $query->condition('base.uid', 0, '>');

    foreach ($aliases as $alias) {
      $query->join('users_field_data', $alias, sprintf('[%s].[uid] = [base].[uid]', $alias));
    }

    $this->assertSame($expected_column !== NULL, $this->patternFilter->addCondition($query, 'user'));

    $conditions = $query->conditions();
    if ($expected_column === NULL) {
      $this->assertCount(2, $conditions);

      return;
    }

    $this->assertCount(3, $conditions);
    $group = $conditions[1]['field'];
    $this->assertInstanceOf(ConditionInterface::class, $group);
    $this->assertSame('OR', $group->conditions()['#conjunction']);
    $this->assertSame($expected_column, $group->conditions()[0]['field']);
    $this->assertSame('LIKE', $group->conditions()[0]['operator']);

    $this->assertSame($expected_uids, $this->fetchSorted($query));
  }

  /**
   * Data provider for testAddCondition().
   *
   * @return array<string, array<int, mixed>>
   *   Test cases.
   */
  public static function dataProviderAddCondition(): array {
    return [
      'table under its own name' => [['users_field_data'], ['%@example.com'], 'users_field_data.mail', ['1', '3']],
      'table under another alias' => [['u'], ['%@example.com'], 'u.mail', ['1', '3']],
      'own name preferred' => [['u', 'users_field_data'], ['qa1%'], 'users_field_data.mail', ['1']],
      'first alias' => [['u', 'u2'], ['editor%'], 'u.mail', ['2']],
      'no patterns' => [['users_field_data'], [], NULL, []],
      'table not in the query' => [[], ['%@example.com'], NULL, []],
    ];
  }

  /**
   * Tests the Search API item IDs of the matching entities.
   *
   * @param string[] $patterns
   *   The user patterns to configure.
   * @param string[] $expected
   *   The expected item IDs.
   */
  #[DataProvider('dataProviderSearchApiItemIds')]
  public function testSearchApiItemIds(array $patterns, array $expected): void {
    $this->testmode->setUserPatterns($patterns);

    $this->assertSame($expected, $this->patternFilter->searchApiItemIds('user'));
  }

  /**
   * Data provider for testSearchApiItemIds().
   *
   * @return array<string, array<int, mixed>>
   *   Test cases.
   */
  public static function dataProviderSearchApiItemIds(): array {
    return [
      'matching users' => [['%@example.com'], ['entity:user/1:en', 'entity:user/3:en']],
      'several patterns' => [['qa1%', 'editor%'], ['entity:user/1:en', 'entity:user/2:en']],
      'no matching user' => [['%@qa.test'], []],
      'no patterns' => [[], []],
    ];
  }

  /**
   * Tests the limit of the Search API item IDs.
   *
   * @param int $extra
   *   Number of matching users to create, in addition to the 2 matching users
   *   from setUp().
   * @param int|null $expected_count
   *   The expected number of item IDs, NULL when no list is expected.
   */
  #[DataProvider('dataProviderSearchApiItemIdsLimit')]
  public function testSearchApiItemIdsLimit(int $extra, ?int $expected_count): void {
    $insert = $this->container->get('database')->insert('users_field_data')->fields(['uid', 'langcode', 'preferred_langcode', 'name', 'mail', 'status', 'created', 'changed', 'access', 'login', 'default_langcode']);

    for ($uid = 100; $uid < 100 + $extra; $uid++) {
      $insert->values([$uid, 'en', 'en', 'qa' . $uid, sprintf('qa%d@example.com', $uid), 1, 0, 0, 0, 0, 1]);
    }

    $insert->execute();

    $this->testmode->setUserPatterns(['%@example.com']);

    $item_ids = $this->patternFilter->searchApiItemIds('user');

    if ($expected_count === NULL) {
      $this->assertNull($item_ids);

      return;
    }

    $this->assertIsArray($item_ids);
    $this->assertCount($expected_count, $item_ids);
  }

  /**
   * Data provider for testSearchApiItemIdsLimit().
   *
   * @return array<string, array<int, int|null>>
   *   Test cases.
   */
  public static function dataProviderSearchApiItemIdsLimit(): array {
    return [
      'at the limit' => [PatternFilter::SEARCH_API_MAX_ITEMS - 2, PatternFilter::SEARCH_API_MAX_ITEMS],
      'over the limit' => [PatternFilter::SEARCH_API_MAX_ITEMS - 1, NULL],
    ];
  }

  /**
   * Tests that an unknown type is rejected.
   *
   * @param string $method
   *   The PatternFilter method that takes the type.
   */
  #[DataProvider('dataProviderUnknownType')]
  public function testUnknownType(string $method): void {
    $this->expectException(\InvalidArgumentException::class);
    $this->expectExceptionMessage('Unknown pattern filter type "media".');

    $this->patternFilter->{$method}('media');
  }

  /**
   * Data provider for testUnknownType().
   *
   * @return array<string, array<int, string>>
   *   Test cases.
   */
  public static function dataProviderUnknownType(): array {
    return [
      'views' => ['views'],
      'patterns' => ['patterns'],
    ];
  }

  /**
   * Fetches the sorted values of a query.
   *
   * @param \Drupal\Core\Database\Query\SelectInterface $query
   *   The query, with a 'value' field.
   *
   * @return string[]
   *   The values.
   */
  protected function fetchSorted(SelectInterface $query): array {
    $values = array_map(strval(...), $query->execute()?->fetchCol() ?? []);
    sort($values);

    return $values;
  }

}
