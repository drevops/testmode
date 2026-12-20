<?php

declare(strict_types=1);

namespace Drupal\Tests\testmode\Kernel;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests that Testmode respects $config[...] overrides from settings.php.
 *
 * @group Testmode
 */
#[Group('Testmode')]
#[RunTestsInSeparateProcesses]
class TestmodeConfigOverrideTest extends TestmodeKernelTestBase {

  /**
   * Tests that a getter of an entity type reflects $config[...] overrides.
   *
   * @param string $getter
   *   Getter method name on Testmode to read the effective value.
   * @param string $entity_type_id
   *   The entity type ID.
   * @param string $name
   *   The value under the 'entity_types' entry: 'views', 'patterns' or
   *   'field'.
   * @param mixed $override_value
   *   Value installed as the $GLOBALS['config'] override.
   * @param mixed $expected_before
   *   Value expected before the override is installed.
   */
  #[DataProvider('dataProviderEntityTypeGetterReflectsOverride')]
  public function testEntityTypeGetterReflectsOverride(string $getter, string $entity_type_id, string $name, mixed $override_value, mixed $expected_before): void {
    $this->assertSame($expected_before, $this->testmode->{$getter}($entity_type_id), sprintf('The stored value is returned by %s() before the override is installed.', $getter));

    $GLOBALS['config']['testmode.settings']['entity_types'][$entity_type_id][$name] = $override_value;
    \Drupal::configFactory()->reset('testmode.settings');

    $this->assertSame($override_value, $this->testmode->{$getter}($entity_type_id), sprintf('%s() returns the overridden value.', $getter));
  }

  /**
   * Data provider for testEntityTypeGetterReflectsOverride().
   *
   * @return array<string, array<int, mixed>>
   *   Test cases.
   */
  public static function dataProviderEntityTypeGetterReflectsOverride(): array {
    return [
      'node views' => ['getViews', 'node', 'views', ['content', 'my_view'], ['content']],
      'term views' => ['getViews', 'taxonomy_term', 'views', ['term_view'], []],
      'user patterns' => ['getPatterns', 'user', 'patterns', ['%qa%'], ['%example%']],
      'node field' => ['getField', 'node', 'field', 'uuid', ''],
      'user field' => ['getField', 'user', 'field', 'name', 'mail'],
    ];
  }

  /**
   * Tests that the terms overview flag reflects $config[...] overrides.
   */
  public function testListTermReflectsOverride(): void {
    $this->assertTrue($this->testmode->getListTerm());

    $GLOBALS['config']['testmode.settings']['list_term'] = FALSE;
    \Drupal::configFactory()->reset('testmode.settings');

    $this->assertFalse($this->testmode->getListTerm());
  }

  /**
   * Tests that an override adds an entity type.
   */
  public function testEntityTypesOverride(): void {
    $this->testmode->setViews('media', ['media']);
    $this->testmode->setPatterns('media', ['[TEST%']);

    $GLOBALS['config']['testmode.settings']['entity_types']['media']['patterns'] = ['[QATEST%'];
    $GLOBALS['config']['testmode.settings']['entity_types']['media']['field'] = 'name';
    $GLOBALS['config']['testmode.settings']['entity_types']['comment'] = ['views' => ['comment'], 'patterns' => ['[QATEST%'], 'field' => ''];
    \Drupal::configFactory()->reset('testmode.settings');

    $this->assertSame(['node', 'taxonomy_term', 'user', 'media', 'comment'], $this->testmode->getEntityTypeIds());
    $this->assertSame(['media'], $this->testmode->getViews('media'));
    $this->assertSame(['[QATEST%'], $this->testmode->getPatterns('media'));
    $this->assertSame('name', $this->testmode->getField('media'));
    $this->assertSame(['comment'], $this->testmode->getViews('comment'));
    $this->assertSame(['[QATEST%'], $this->testmode->getPatterns('comment'));
    $this->assertSame('', $this->testmode->getField('comment'));
  }

}
