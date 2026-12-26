<?php

declare(strict_types=1);

namespace Drupal\Tests\testmode\Unit;

use Drupal\Tests\UnitTestCase;
use Drupal\testmode\Testmode;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests the Testmode module.
 *
 * @group Testmode
 */
#[Group('Testmode')]
class TestmodeTest extends UnitTestCase {

  /**
   * Tests Testmode::matchLike().
   */
  #[DataProvider('dataProviderMatchLike')]
  public function testMatchLike(string $pattern, string $subject, bool $expected): void {
    $actual = Testmode::matchLike($pattern, $subject);
    $this->assertSame($expected, $actual);
  }

  /**
   * Data provider for testMatchLike().
   *
   * @return array<array<mixed>>
   *   Test cases.
   */
  public static function dataProviderMatchLike(): array {
    return [
      ['', '', TRUE],
      ['t', 't', TRUE],
      ['t', 'text', FALSE],
      ['text', 't', FALSE],
      ['text', 'text', TRUE],
      ['text', 'moretextmore', FALSE],

      // Case-insensitive.
      ['TEXT', 'text', TRUE],
      ['text%', 'TEXTMORE', TRUE],

      // Any number of characters, including none.
      ['text%', 'text', TRUE],
      ['text%', 'textmore', TRUE],
      ['text%suffix', 'textmoresuffix', TRUE],
      ['%text', 'text', TRUE],
      ['%text', 'moretext', TRUE],
      ['prefix%text', 'prefixmoretext', TRUE],
      ['%text%', 'text', TRUE],
      ['%text%', 'moretextmore', TRUE],
      ['prefix%text%suffix', 'prefixmoretextmoresuffix', TRUE],

      // Single character.
      ['text_', 'text', FALSE],
      ['_text', 'text', FALSE],
      ['_text_', 'text', FALSE],
      ['text_', 'textA', TRUE],
      ['text__', 'textAB', TRUE],
      ['_text', 'Atext', TRUE],
      ['__text', 'ABtext', TRUE],
      ['__text__', 'ABtextAB', TRUE],
      ['prefix_text_suffix', 'prefixAtextAsuffix', TRUE],
      ['prefix_text_suffix', 'prefixABtextABsuffix', FALSE],

      // Mix of a single character and any number of characters.
      ['text_%', 'text', FALSE],
      ['text_%', 'textA', TRUE],
      ['text_%', 'textAB', TRUE],

      // Regex escape characters.
      ['[text', '[text', TRUE],
      ['[text%', '[text', TRUE],
      ['[text%', '[textsuffix', TRUE],
      ['[text_', '[textA', TRUE],
      ['_[text%', 'A[text', TRUE],
      ['_[text%', 'A[textsuffix', TRUE],

      // LIKE escape characters.
      ['text\%', 'text%', TRUE],
      ['text\%suffix', 'text%suffix', TRUE],
      ['text\_', 'text_', TRUE],
      ['text\_', 'textA', FALSE],
      ['text\_', 'text_suffix', FALSE],
      ['text\\', 'text\\', TRUE],

      // Mix of normal and escape LIKE characters.
      ['text\%text2%', 'text%text2suffix', TRUE],

      // Regex delimiter and metacharacters.
      ['a/b', 'a/b', TRUE],
      ['%/%', 'path/to', TRUE],
      ['a.c', 'abc', FALSE],
      ['.*', 'anything', FALSE],

      // Multibyte characters and new lines.
      ['caf_', 'café', TRUE],
      ['%', "line\nline", TRUE],
      ['a_b', "a\nb", TRUE],
    ];
  }

  /**
   * Tests Testmode::matchWildcard().
   *
   * @param string $pattern
   *   The wildcard pattern.
   * @param string $subject
   *   The subject.
   * @param bool $expected
   *   Whether the pattern matches.
   */
  #[DataProvider('dataProviderMatchWildcard')]
  public function testMatchWildcard(string $pattern, string $subject, bool $expected): void {
    $this->assertSame($expected, Testmode::matchWildcard($pattern, $subject));
  }

  /**
   * Data provider for testMatchWildcard().
   *
   * @return array<string, array<int, mixed>>
   *   Test cases.
   */
  public static function dataProviderMatchWildcard(): array {
    return [
      'exact' => ['content', 'content', TRUE],
      'different' => ['content', 'frontpage', FALSE],
      'whole subject only' => ['content', 'content_moderation', FALSE],
      'suffix' => ['media_*', 'media_library', TRUE],
      'prefix' => ['*_people', 'user_admin_people', TRUE],
      'middle' => ['user_*_people', 'user_admin_people', TRUE],
      'empty match' => ['media*', 'media', TRUE],
      'several wildcards' => ['*_*', 'field_name', TRUE],
      'only a wildcard' => ['*', '', TRUE],
      'case-sensitive' => ['Media_*', 'media_library', FALSE],
      'dot is literal' => ['media.library', 'media_library', FALSE],
      'question mark is literal' => ['media?', 'medias', FALSE],
      'brackets are literal' => ['[ab]', 'a', FALSE],
      'slash is literal' => ['a/b', 'a/b', TRUE],
      'new line' => ['a*b', "a\nb", TRUE],
    ];
  }

  /**
   * Tests Testmode::multilineToArray().
   *
   * @param string|array<string> $string
   *   The string or array of strings under test.
   * @param array<string> $expected
   *   The expected array of strings.
   */
  #[DataProvider('dataProviderMultilineToArray')]
  public function testMultilineToArray(string|array $string, array $expected): void {
    $actual = Testmode::multilineToArray($string);
    $this->assertSame($expected, $actual);
  }

  /**
   * Data provider for testMultilineToArray().
   *
   * @return array<array<mixed>>
   *   Test cases.
   */
  public static function dataProviderMultilineToArray(): array {
    return [
      ['', []],
      [' ', []],
      ['a', ['a']],
      [
        'a
        b', ['a', 'b'],
      ],
      [
        'a aa
        b', ['a aa', 'b'],
      ],
      [
        'a aa
        b
        c', ['a aa', 'b', 'c'],
      ],
      [
        'a aa
        b

        c', ['a aa', 'b', 'c'],
      ],
      // Lines that PHP treats as empty.
      ['0', ['0']],
      ["0\n\n1", ['0', '1']],
      // Array as input.
      [
        ['a', 'b'], ['a', 'b'],
      ],
      [['0', ' ', ' b '], ['0', 'b']],
    ];
  }

  /**
   * Tests Testmode::arrayToMultiline().
   *
   * @param array<string>|string $array
   *   The array under test.
   * @param string $expected
   *   The expected string.
   */
  #[DataProvider('dataProviderArrayToMultiline')]
  public function testArrayToMultiline(array|string $array, string $expected): void {
    $actual = Testmode::arrayToMultiline($array);
    $this->assertSame($expected, $actual);
  }

  /**
   * Data provider for testArrayToMultiline().
   *
   * @return array<array<mixed>>
   *   Test cases.
   */
  public static function dataProviderArrayToMultiline(): array {
    return [
      [[], ''],
      [[''], ''],
      [['', ''], ''],
      [[' ', ''], ' '],
      [['a'], 'a'],
      [
        ['a', 'b'], 'a' . PHP_EOL . 'b',
      ],
      [[' a ', 'b'], ' a ' . PHP_EOL . 'b'],
      [[' a ', '', 'b'], ' a ' . PHP_EOL . 'b'],
      [[' a ', ' ', 'b'], ' a ' . PHP_EOL . ' ' . PHP_EOL . 'b'],
      [['0', '', '1'], '0' . PHP_EOL . '1'],
      // String as input.
      ['', ''],
      ['a', 'a'],
      ['0', '0'],
    ];
  }

}
