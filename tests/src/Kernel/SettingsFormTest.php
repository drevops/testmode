<?php

declare(strict_types=1);

namespace Drupal\Tests\testmode\Kernel;

use Drupal\Core\Form\FormState;
use Drupal\testmode\Form\SettingsForm;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the Testmode settings form.
 *
 * @group Testmode
 */
#[Group('Testmode')]
#[RunTestsInSeparateProcesses]
class SettingsFormTest extends TestmodeKernelTestBase {

  /**
   * Tests that the form shows the saved settings.
   */
  public function testBuildForm(): void {
    $this->testmode->setNodeViews(['content', 'node_view']);
    $this->testmode->setTermViews(['term_view']);
    $this->testmode->setUserViews(['user_admin_people']);
    $this->testmode->setListTerm(FALSE);
    $this->testmode->setNodePatterns(['[TEST%', '[QA%']);
    $this->testmode->setTermPatterns(['[TERM%']);
    $this->testmode->setUserPatterns(['%@example.com']);
    $this->testmode->setSearchApiMaxItems(50);
    $this->testmode->enableTestMode();

    $form = $this->container->get('form_builder')->getForm(SettingsForm::class);

    $this->assertSame('testmode_config_form', $form['#form_id']);
    $this->assertSame(1, $form['mode']['#default_value']);
    $this->assertSame('content' . PHP_EOL . 'node_view', $form['lists']['views_node']['#default_value']);
    $this->assertSame('term_view', $form['lists']['views_term']['#default_value']);
    $this->assertSame('user_admin_people', $form['lists']['views_user']['#default_value']);
    $this->assertFalse($form['lists']['list_term']['#default_value']);
    $this->assertSame(50, $form['lists']['search_api_max_items']['#default_value']);
    $this->assertSame('[TEST%' . PHP_EOL . '[QA%', $form['patterns']['pattern_node']['#default_value']);
    $this->assertSame('[TERM%', $form['patterns']['pattern_term']['#default_value']);
    $this->assertSame('%@example.com', $form['patterns']['pattern_user']['#default_value']);

    $this->testmode->disableTestMode();

    $form = $this->container->get('form_builder')->getForm(SettingsForm::class);

    $this->assertSame(0, $form['mode']['#default_value']);
  }

  /**
   * Tests that a submission saves the settings and the mode.
   *
   * @param array<string, mixed> $values
   *   The submitted values.
   * @param array<string, mixed> $expected
   *   The expected getter results, keyed by getter name.
   */
  #[DataProvider('dataProviderSubmitForm')]
  public function testSubmitForm(array $values, array $expected): void {
    $form_state = (new FormState())->setValues($values + ['op' => 'Save configuration']);

    $this->container->get('form_builder')->submitForm(SettingsForm::class, $form_state);

    $this->assertSame([], $form_state->getErrors());

    foreach ($expected as $getter => $value) {
      $this->assertSame($value, $this->testmode->{$getter}(), sprintf('%s() returns the submitted value.', $getter));
    }
  }

  /**
   * Data provider for testSubmitForm().
   *
   * @return array<string, array<int, mixed>>
   *   Test cases.
   */
  public static function dataProviderSubmitForm(): array {
    return [
      'enabled with lists' => [
        [
          'mode' => '1',
          'views_node' => "content\r\nnode_view\n",
          'views_term' => 'term_view',
          'views_user' => "  user_admin_people  \n\n",
          'list_term' => 1,
          'search_api_max_items' => '50',
          'pattern_node' => "[TEST%\n[QA%",
          'pattern_term' => '[TERM%',
          'pattern_user' => '%@example.com',
        ],
        [
          'isTestMode' => TRUE,
          'getNodeViews' => ['content', 'node_view'],
          'getTermViews' => ['term_view'],
          'getUserViews' => ['user_admin_people'],
          'getListTerm' => TRUE,
          'getSearchApiMaxItems' => 50,
          'getNodePatterns' => ['[TEST%', '[QA%'],
          'getTermPatterns' => ['[TERM%'],
          'getUserPatterns' => ['%@example.com'],
        ],
      ],
      'disabled with empty lists' => [
        [
          'mode' => '0',
          'views_node' => '',
          'views_term' => '',
          'views_user' => "\n",
          // A programmatic submission unchecks a checkbox with NULL; any other
          // value checks it.
          'list_term' => NULL,
          'search_api_max_items' => '1',
          'pattern_node' => '',
          'pattern_term' => '',
          'pattern_user' => '',
        ],
        [
          'isTestMode' => FALSE,
          'getNodeViews' => [],
          'getTermViews' => [],
          'getUserViews' => [],
          'getListTerm' => FALSE,
          'getSearchApiMaxItems' => 1,
          'getNodePatterns' => [],
          'getTermPatterns' => [],
          'getUserPatterns' => [],
        ],
      ],
    ];
  }

  /**
   * Tests a direct submission whose form state holds no list values.
   */
  public function testSubmitFormWithoutValues(): void {
    $form_object = $this->container->get('class_resolver')->getInstanceFromDefinition(SettingsForm::class);

    $form = [];
    $form_state = (new FormState())->setValues(['mode' => '1']);
    $form_object->submitForm($form, $form_state);

    $this->assertTrue($this->testmode->isTestMode());
    $this->assertSame([], $this->testmode->getNodeViews());
    $this->assertSame([], $this->testmode->getTermViews());
    $this->assertFalse($this->testmode->getListTerm());
    $this->assertSame([], $this->testmode->getUserViews());
    $this->assertSame([], $this->testmode->getNodePatterns());
    $this->assertSame([], $this->testmode->getTermPatterns());
    $this->assertSame([], $this->testmode->getUserPatterns());
    $this->assertSame(1000, $this->testmode->getSearchApiMaxItems());
  }

  /**
   * Tests that the form rejects a Search API item limit below 1.
   */
  public function testSubmitFormRejectsZeroLimit(): void {
    $form_state = (new FormState())->setValues(['mode' => '0', 'search_api_max_items' => '0', 'op' => 'Save configuration']);

    $this->container->get('form_builder')->submitForm(SettingsForm::class, $form_state);

    $this->assertArrayHasKey('search_api_max_items', $form_state->getErrors());
    $this->assertSame(1000, $this->testmode->getSearchApiMaxItems());
  }

}
