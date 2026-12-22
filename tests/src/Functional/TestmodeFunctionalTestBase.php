<?php

declare(strict_types=1);

namespace Drupal\Tests\testmode\Functional;

use Drupal\Core\Language\LanguageInterface;
use Drupal\Tests\testmode\Traits\TestmodeFilterTrait;
use Drupal\Tests\views\Functional\ViewTestBase;
use Drupal\entity_test\Entity\EntityTestMul;
use Drupal\taxonomy\Entity\Term;
use Drupal\taxonomy\Entity\Vocabulary;
use Drupal\testmode\Testmode;
use Drupal\views\Tests\ViewTestData;

/**
 * Base class for Testmode functional tests.
 */
abstract class TestmodeFunctionalTestBase extends ViewTestBase {

  use TestmodeFilterTrait;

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
   * The Testmode service.
   */
  protected Testmode $testmode;

  /**
   * The vocabulary that holds the created terms.
   */
  protected Vocabulary $vocabulary;

  /**
   * {@inheritdoc}
   */
  protected function setUp($import_test_views = TRUE, $modules = ['testmode_test']): void {
    // The article type is created before the test views are imported.
    parent::setUp(FALSE);

    if ($import_test_views) {
      $this->drupalCreateContentType(['type' => 'article']);

      ViewTestData::createTestViews(static::class, $modules);
    }

    $this->testmode = Testmode::getInstance();
  }

  /**
   * Logs in as an administrator.
   */
  protected function drupalLoginAdmin(): void {
    $user = $this->createUser([], NULL, TRUE);
    $this->drupalLogin($user);
  }

  /**
   * Creates entities that the patterns of their type match or do not match.
   *
   * Nodes, terms and test entities are matched by the '[TEST%' and
   * '[OTHERTEST%' patterns. Users are matched by the '%@example.com' and
   * '%@otherexample.com' patterns. Matching terms have a higher weight, so
   * term trees list them after the other terms under any collation.
   *
   * @param string $type
   *   The type: 'node', 'term', 'user' or 'entity_test_mul'.
   * @param int $count
   *   The number of entities that do not match, in addition to 2.
   *
   * @return array{matching: string[], other: string[]}
   *   The labels of the created entities: node titles, term names, user names
   *   or test entity names.
   */
  protected function createEntities(string $type, int $count = 0): array {
    $word = match ($type) {
      'node' => 'Article',
      'term' => 'Term',
      'user' => 'User',
      'entity_test_mul' => 'Entity',
      default => throw new \InvalidArgumentException(sprintf('Unknown type "%s".', $type)),
    };

    $labels = ['matching' => [], 'other' => []];

    for ($i = 1; $i <= $count + 2; $i++) {
      $labels['other'][] = $this->createEntity($type, sprintf('%s %d %s', $word, $i, $this->randomMachineName()), 'somedomain.com');
    }

    foreach (['[TEST]' => 'example.com', '[OTHERTEST]' => 'otherexample.com'] as $prefix => $domain) {
      for ($j = 1; $j <= 2; $j++) {
        $labels['matching'][] = $this->createEntity($type, sprintf('%s %s %d %s', $prefix, $word, $i++, $this->randomMachineName()), $domain, 1);
      }
    }

    return $labels;
  }

  /**
   * Gets the patterns that match the entities from createEntities().
   *
   * @param string $type
   *   The type: 'node', 'term' or 'user'.
   *
   * @return string[]
   *   The patterns.
   */
  protected function patterns(string $type): array {
    return $type === 'user' ? ['%@example.com', '%@otherexample.com'] : ['[TEST%', '[OTHERTEST%'];
  }

  /**
   * Saves the filter that matches the label field of a type to patterns.
   *
   * Nodes, terms and users use their installed filter, so no other filter of
   * the type applies.
   *
   * @param string $type
   *   The type: 'node', 'term', 'user' or 'entity_test_mul'.
   * @param string[] $patterns
   *   The patterns.
   * @param array<string, mixed> $values
   *   Other values of the filter, as for saveFilter().
   */
  protected function filterByPatterns(string $type, array $patterns, array $values): void {
    [$id, $entity_type_id, $field] = match ($type) {
      'node' => ['node_title', 'node', 'title'],
      'term' => ['taxonomy_term_name', 'taxonomy_term', 'name'],
      'user' => ['user_mail', 'user', 'mail'],
      'entity_test_mul' => ['entity_test_mul_name', 'entity_test_mul', 'name'],
      default => throw new \InvalidArgumentException(sprintf('Unknown type "%s".', $type)),
    };

    $this->saveFilter($id, $entity_type_id, [[$field, 'LIKE', $patterns]], $values);
  }

  /**
   * Asserts that the page shows only the given labels.
   *
   * @param string[] $visible
   *   Labels that the page shows.
   * @param string[] $hidden
   *   Labels that the page does not show.
   */
  protected function assertLabels(array $visible, array $hidden): void {
    foreach ($visible as $label) {
      $this->assertSession()->pageTextContains($label);
    }

    foreach ($hidden as $label) {
      $this->assertSession()->pageTextNotContains($label);
    }
  }

  /**
   * Creates an entity.
   *
   * @param string $type
   *   The type: 'node', 'term', 'user' or 'entity_test_mul'.
   * @param string $label
   *   The node title, term name, user name or test entity name.
   * @param string $domain
   *   The mail domain of a user.
   * @param int $weight
   *   The weight of a term.
   *
   * @return string
   *   The label.
   */
  protected function createEntity(string $type, string $label, string $domain, int $weight = 0): string {
    match ($type) {
      'node' => $this->drupalCreateNode(['type' => 'article', 'title' => $label]),
      'term' => $this->createTerm($label, $weight),
      'user' => $this->drupalCreateUser([], $label, FALSE, ['mail' => str_replace(' ', '_', $label) . '@' . $domain]),
      'entity_test_mul' => EntityTestMul::create(['name' => $label])->save(),
      default => throw new \InvalidArgumentException(sprintf('Unknown type "%s".', $type)),
    };

    return $label;
  }

  /**
   * Creates a term in the 'testmode_tags' vocabulary.
   *
   * @param string $name
   *   The term name.
   * @param int $weight
   *   The term weight.
   *
   * @return \Drupal\taxonomy\Entity\Term
   *   The created term.
   */
  protected function createTerm(string $name, int $weight = 0): Term {
    if (!isset($this->vocabulary)) {
      $this->vocabulary = Vocabulary::create(['name' => 'Testmode tags', 'vid' => 'testmode_tags']);
      $this->vocabulary->save();
    }

    $term = Term::create([
      'name' => $name,
      'vid' => $this->vocabulary->id(),
      'weight' => $weight,
      'langcode' => LanguageInterface::LANGCODE_NOT_SPECIFIED,
    ]);
    $term->save();

    return $term;
  }

}
