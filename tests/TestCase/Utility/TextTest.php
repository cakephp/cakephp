<?php
declare(strict_types=1);

/**
 * CakePHP(tm) : Rapid Development Framework (https://cakephp.org)
 * Copyright (c) Cake Software Foundation, Inc. (https://cakefoundation.org)
 *
 * Licensed under The MIT License
 * Redistributions of files must retain the above copyright notice.
 *
 * @copyright     Copyright (c) Cake Software Foundation, Inc. (https://cakefoundation.org)
 * @link          https://cakephp.org CakePHP(tm) Project
 * @since         1.2.0
 * @license       https://opensource.org/licenses/mit-license.php MIT License
 */
namespace Cake\Test\TestCase\Utility;

use Cake\Core\Configure;
use Cake\I18n\DateTime;
use Cake\TestSuite\TestCase;
use Cake\Utility\Text;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionMethod;
use ReflectionProperty;
use Transliterator;

/**
 * TextTest class
 */
class TextTest extends TestCase
{
    /**
     * The default transliterator and its id before the test, restored after it.
     *
     * @var array{0: \Transliterator|null, 1: string}
     */
    protected array $transliterator;

    /**
     * @var \Cake\Utility\Text
     */
    protected $Text;

    /**
     * @var string
     */
    protected $encoding;

    protected function setUp(): void
    {
        parent::setUp();
        $this->transliterator = [
            new ReflectionProperty(Text::class, 'defaultTransliterator')->getValue(),
            new ReflectionProperty(Text::class, 'defaultTransliteratorId')->getValue(),
        ];
        $this->encoding = mb_internal_encoding();
        $this->Text = new Text();
    }

    protected function tearDown(): void
    {
        parent::tearDown();
        new ReflectionProperty(Text::class, 'defaultTransliterator')->setValue(null, $this->transliterator[0]);
        new ReflectionProperty(Text::class, 'defaultTransliteratorId')->setValue(null, $this->transliterator[1]);
        mb_internal_encoding($this->encoding);
        unset($this->Text);
    }

    /**
     * testUuidGeneration method
     */
    public function testUuidGeneration(): void
    {
        $result = Text::uuid();
        $pattern = '/^[a-f0-9]{8}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{12}$/';
        $match = (bool)preg_match($pattern, $result);
        $this->assertTrue($match);
    }

    /**
     * testMultipleUuidGeneration method
     */
    public function testMultipleUuidGeneration(): void
    {
        $check = [];
        $count = mt_rand(10, 1000);
        $pattern = '/^[a-f0-9]{8}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{12}$/';

        for ($i = 0; $i < $count; $i++) {
            $result = Text::uuid();
            $match = (bool)preg_match($pattern, $result);
            $this->assertTrue($match);
            $this->assertNotContains($result, $check);
            $check[] = $result;
        }
    }

    /**
     * testUuidGenerationWithClosure method
     */
    public function testUuidGenerationWithClosure(): void
    {
        $customUuid = 'custom-uuid-12345678-1234-1234-1234-123456789012';
        Configure::write('Text.uuidGenerator', function () use ($customUuid) {
            return $customUuid;
        });

        $result = Text::uuid();
        $this->assertSame($customUuid, $result);

        // Clean up
        Configure::delete('Text.uuidGenerator');

        // Test that it falls back to default implementation
        $result = Text::uuid();
        $pattern = '/^[a-f0-9]{8}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{12}$/';
        $match = (bool)preg_match($pattern, $result);
        $this->assertTrue($match);
    }

    /**
     * testInsert method
     */
    public function testInsert(): void
    {
        $string = 'some string';
        $expected = 'some string';
        $result = Text::insert($string, []);
        $this->assertSame($expected, $result);

        $string = '2 + 2 = {sum}. Cake is {adjective}.';
        $expected = '2 + 2 = 4. Cake is yummy.';
        $result = Text::insert($string, ['sum' => '4', 'adjective' => 'yummy']);
        $this->assertSame($expected, $result);

        $string = '2 + 2 = %sum. Cake is %adjective.';
        $result = Text::insert($string, ['sum' => '4', 'adjective' => 'yummy'], ['before' => '%', 'after' => '']);
        $this->assertSame($expected, $result);

        $string = '2 + 2 = 2sum2. Cake is 9adjective9.';
        $result = Text::insert($string, ['sum' => '4', 'adjective' => 'yummy'], ['format' => '/([\d])%s\\1/']);
        $this->assertSame($expected, $result);

        $string = '2 + 2 = 12sum21. Cake is 23adjective45.';
        $expected = '2 + 2 = 4. Cake is 23adjective45.';
        $result = Text::insert($string, ['sum' => '4', 'adjective' => 'yummy'], ['format' => '/([\d])([\d])%s\\2\\1/']);
        $this->assertSame($expected, $result);

        $string = '{web} {web_site}';
        $expected = 'www http';
        $result = Text::insert($string, ['web' => 'www', 'web_site' => 'http']);
        $this->assertSame($expected, $result);

        $string = '2 + 2 = <sum. Cake is <adjective>.';
        $expected = '2 + 2 = <sum. Cake is yummy.';
        $result = Text::insert($string, ['sum' => '4', 'adjective' => 'yummy'], ['before' => '<', 'after' => '>']);
        $this->assertSame($expected, $result);

        $string = '2 + 2 = \{sum}. Cake is {adjective}.';
        $expected = '2 + 2 = {sum}. Cake is yummy.';
        $result = Text::insert($string, ['sum' => '4', 'adjective' => 'yummy']);
        $this->assertSame($expected, $result);

        $string = '2 + 2 = !{sum}. Cake is {adjective}.';
        $result = Text::insert($string, ['sum' => '4', 'adjective' => 'yummy'], ['escape' => '!']);
        $this->assertSame($expected, $result);

        $string = '2 + 2 = \%sum. Cake is %adjective.';
        $expected = '2 + 2 = %sum. Cake is yummy.';
        $result = Text::insert($string, ['sum' => '4', 'adjective' => 'yummy'], ['before' => '%', 'after' => '']);
        $this->assertSame($expected, $result);

        $string = '{a} {b} \{a} {a}';
        $expected = '1 2 {a} 1';
        $result = Text::insert($string, ['a' => 1, 'b' => 2]);
        $this->assertSame($expected, $result);

        $string = '{a} {b} {c}';
        $expected = '2 3';
        $result = Text::insert($string, ['b' => 2, 'c' => 3], ['clean' => true]);
        $this->assertSame($expected, $result);

        $string = '{a} {b} {c}';
        $expected = '1 3';
        $result = Text::insert($string, ['a' => 1, 'c' => 3], ['clean' => true]);
        $this->assertSame($expected, $result);

        $string = '{a} {b} {c}';
        $expected = '2 3';
        $result = Text::insert($string, ['b' => 2, 'c' => 3], ['clean' => true]);
        $this->assertSame($expected, $result);

        $string = '{a} {b} and {c}';
        $expected = '2 and 3';
        $result = Text::insert($string, ['b' => 2, 'c' => 3], ['clean' => true]);
        $this->assertSame($expected, $result);

        $string = '"{a}, {b} and {c}"';
        $expected = '"1, 2"';
        $result = Text::insert($string, ['a' => 1, 'b' => 2], ['clean' => true]);
        $this->assertSame($expected, $result);

        $string = '"${a}, ${b} and ${c}"';
        $expected = '"1, 2"';
        $result = Text::insert($string, ['a' => 1, 'b' => 2], ['before' => '${', 'after' => '}', 'clean' => true]);
        $this->assertSame($expected, $result);

        $string = '<img src="{src}" alt="{alt}" class="foo {extra} bar"/>';
        $expected = '<img src="foo" class="foo bar"/>';
        $result = Text::insert($string, ['src' => 'foo'], ['clean' => 'html']);

        $this->assertSame($expected, $result);

        $string = '<img src="{src}" class="{no} {extra}"/>';
        $expected = '<img src="foo"/>';
        $result = Text::insert($string, ['src' => 'foo'], ['clean' => 'html']);
        $this->assertSame($expected, $result);

        $string = '<img src="{src}" class="{no} {extra}"/>';
        $expected = '<img src="foo" class="bar"/>';
        $result = Text::insert($string, ['src' => 'foo', 'extra' => 'bar'], ['clean' => 'html']);
        $this->assertSame($expected, $result);

        $result = Text::insert('update saved_urls set url = {url} where id = {id}', [
            'url' => 'http://www.testurl.com/param1:url/param2:id',
            'id' => 1,
        ]);
        $expected = 'update saved_urls set url = http://www.testurl.com/param1:url/param2:id where id = 1';
        $this->assertSame($expected, $result);

        $result = Text::insert('{me} cake. {subject} {verb} fantastic.', [
            'me' => 'I {verb}',
            'subject' => 'cake',
            'verb' => 'is',
        ]);
        $expected = 'I {verb} cake. cake is fantastic.';
        $this->assertSame($expected, $result);

        $result = Text::insert(
            ':I.am: :not.yet: passing.',
            ['I.am' => 'We are'],
            ['before' => ':', 'after' => ':', 'clean' => ['replacement' => ' of course', 'method' => 'text']],
        );
        $expected = 'We are of course passing.';
        $this->assertSame($expected, $result);

        $result = Text::insert(
            ':I.am: :not.yet: passing.',
            ['I.am' => 'We are'],
            ['before' => ':', 'after' => ':', 'clean' => true],
        );
        $expected = 'We are passing.';
        $this->assertSame($expected, $result);

        $string = 'switching {timeout} / {timeout_count}';
        $expected = 'switching 5 / 10';
        $result = Text::insert($string, ['timeout' => 5, 'timeout_count' => 10]);
        $this->assertSame($expected, $result);

        $string = 'switching {timeout} / {timeout_count}';
        $expected = 'switching 5 / 10';
        $result = Text::insert($string, ['timeout_count' => 10, 'timeout' => 5]);
        $this->assertSame($expected, $result);

        $string = 'switching {timeout_count} by {timeout}';
        $expected = 'switching 10 by 5';
        $result = Text::insert($string, ['timeout' => 5, 'timeout_count' => 10]);
        $this->assertSame($expected, $result);

        $string = 'switching {timeout_count} by {timeout}';
        $expected = 'switching 10 by 5';
        $result = Text::insert($string, ['timeout_count' => 10, 'timeout' => 5]);
        $this->assertSame($expected, $result);

        $string = 'inserting a {user.email}';
        $expected = 'inserting a security@example.com';
        $result = Text::insert($string, [
            'user.email' => 'security@example.com',
            'user.id' => 2,
            'user.created' => DateTime::parse('2016-01-01'),
        ]);
        $this->assertSame($expected, $result);

        $string = 'Sum is {sum} ({ob}).';
        $expected = 'Sum is 26083 (foo).';
        $result = Text::insert($string, ['sum' => 26083, 'ob' => 'foo']); // crc32('ob') = 26083
        $this->assertSame($expected, $result);
    }

    public function testCleanInsert(): void
    {
        $result = Text::cleanInsert('{incomplete}', [
            'clean' => true,
            'before' => '{',
            'after' => '}',
        ]);
        $this->assertSame('', $result);

        $result = Text::cleanInsert(
            '{incomplete}',
            [
                'clean' => ['method' => 'text', 'replacement' => 'complete'],
                'before' => '{',
                'after' => '}',
            ],
        );
        $this->assertSame('complete', $result);

        $result = Text::cleanInsert('{in.complete}', [
            'clean' => true,
            'before' => '{',
            'after' => '}',
        ]);
        $this->assertSame('', $result);

        $result = Text::cleanInsert(
            '{in.complete} and',
            [
                'clean' => true,
                'before' => '{',
                'after' => '}',
            ],
        );
        $this->assertSame('', $result);

        $result = Text::cleanInsert('{in.complete} or stuff', [
            'clean' => true,
            'before' => '{',
            'after' => '}',
        ]);
        $this->assertSame('stuff', $result);

        $result = Text::cleanInsert(
            '<p class="{missing}" id="{missing}">Text here</p>',
            ['clean' => 'html', 'before' => '{', 'after' => '}'],
        );
        $this->assertSame('<p>Text here</p>', $result);

        $result = Text::cleanInsert(':incomplete', [
            'clean' => true,
            'before' => ':',
            'after' => '',
        ]);
        $this->assertSame('', $result);

        $result = Text::cleanInsert(
            ':incomplete',
            [
                'clean' => ['method' => 'text', 'replacement' => 'complete'],
                'before' => ':',
                'after' => '',
            ],
        );
        $this->assertSame('complete', $result);

        $result = Text::cleanInsert(':in.complete', [
            'clean' => true,
            'before' => ':',
            'after' => '',
        ]);
        $this->assertSame('', $result);

        $result = Text::cleanInsert(
            ':in.complete and',
            [
                'clean' => true,
                'before' => ':',
                'after' => '',
            ],
        );
        $this->assertSame('', $result);

        $result = Text::cleanInsert(':in.complete or stuff', [
            'clean' => true,
            'before' => ':',
            'after' => '',
        ]);
        $this->assertSame('stuff', $result);

        $result = Text::cleanInsert(
            '<p class=":missing" id=":missing">Text here</p>',
            ['clean' => 'html', 'before' => ':', 'after' => ''],
        );
        $this->assertSame('<p>Text here</p>', $result);
    }

    /**
     * Tests that non-insertable variables (i.e. arrays) are skipped when used as values in
     * Text::insert().
     */
    public function testAutoIgnoreBadInsertData(): void
    {
        $data = ['foo' => 'alpha', 'bar' => 'beta', 'fale' => []];
        $result = Text::insert('({foo} > {bar} || {fale}!)', $data, ['clean' => 'text']);
        $this->assertSame('(alpha > beta || !)', $result);
    }

    /**
     * testTokenize method
     */
    public function testTokenize(): void
    {
        $result = Text::tokenize('A,(short,boring test)');
        $expected = ['A', '(short,boring test)'];
        $this->assertSame($expected, $result);

        $result = Text::tokenize('A,(short,more interesting( test)');
        $expected = ['A', '(short,more interesting( test)'];
        $this->assertSame($expected, $result);

        $result = Text::tokenize('A,(short,very interesting( test))');
        $expected = ['A', '(short,very interesting( test))'];
        $this->assertSame($expected, $result);

        $result = Text::tokenize('"single tag"', ' ', '"', '"');
        $expected = ['"single tag"'];
        $this->assertSame($expected, $result);

        $result = Text::tokenize('tagA "single tag" tagB', ' ', '"', '"');
        $expected = ['tagA', '"single tag"', 'tagB'];
        $this->assertSame($expected, $result);

        $result = Text::tokenize('tagA "first tag" tagB "second tag" tagC', ' ', '"', '"');
        $expected = ['tagA', '"first tag"', 'tagB', '"second tag"', 'tagC'];
        $this->assertSame($expected, $result);

        // Ideographic width space.
        $result = Text::tokenize("tagA\xe3\x80\x80\"single\xe3\x80\x80tag\"\xe3\x80\x80tagB", "\xe3\x80\x80", '"', '"');
        $expected = ['tagA', '"single　tag"', 'tagB'];
        $this->assertSame($expected, $result);
    }

    public function testReplaceWithQuestionMarkInString(): void
    {
        $string = '{a}, {b} and {c}?';
        $expected = '2 and 3?';
        $result = Text::insert($string, ['b' => 2, 'c' => 3], ['clean' => true]);
        $this->assertSame($expected, $result);
    }

    /**
     * test that wordWrap() works the same as built-in wordwrap function
     */
    #[DataProvider('wordWrapProvider')]
    public function testWordWrap(string $text, int $width, string $break = "\n", bool $cut = false): void
    {
        $result = Text::wordWrap($text, $width, $break, $cut);
        $expected = wordwrap($text, $width, $break, $cut);
        $this->assertTextEquals($expected, $result, 'Text not wrapped same as built-in function.');
    }

    /**
     * data provider for testWordWrap method
     */
    public static function wordWrapProvider(): array
    {
        return [
            [
                'The quick brown fox jumped over the lazy dog.',
                33,
            ],
            [
                'A very long woooooooooooord.',
                8,
            ],
            [
                'A very long woooooooooooord. Right.',
                8,
            ],
        ];
    }

    /**
     * test that wordWrap() properly handle unicode strings.
     */
    public function testWordWrapUnicodeAware(): void
    {
        $text = 'Но вим омниюм факёльиси элыктрам, мюнырэ лэгыры векж ыт. Выльёт квюандо нюмквуам ты кюм. Зыд эю рыбюм.';
        $result = Text::wordWrap($text, 33, "\n", true);
        $expected = <<<TEXT
            Но вим омниюм факёльиси элыктрам,
            мюнырэ лэгыры векж ыт. Выльёт квю
            андо нюмквуам ты кюм. Зыд эю рыбю
            м.
            TEXT;
        $this->assertTextEquals($expected, $result, 'Text not wrapped.');

        $text = 'Но вим омниюм факёльиси элыктрам, мюнырэ лэгыры векж ыт. Выльёт квюандо нюмквуам ты кюм. Зыд эю рыбюм.';
        $result = Text::wordWrap($text, 33, "\n");
        $expected = <<<TEXT
            Но вим омниюм факёльиси элыктрам,
            мюнырэ лэгыры векж ыт. Выльёт
            квюандо нюмквуам ты кюм. Зыд эю
            рыбюм.
            TEXT;
        $this->assertTextEquals($expected, $result, 'Text not wrapped.');
    }

    /**
     * test that wordWrap() properly handle newline characters.
     */
    public function testWordWrapNewlineAware(): void
    {
        $text = 'This is a line that is almost the 55 chars long.
This is a new sentence which is manually newlined, but is so long it needs two lines.';
        $result = Text::wordWrap($text, 55);
        $expected = <<<TEXT
            This is a line that is almost the 55 chars long.
            This is a new sentence which is manually newlined, but
            is so long it needs two lines.
            TEXT;
        $this->assertTextEquals($expected, $result, 'Text not wrapped.');
    }

    /**
     * test that wordWrap() does not repeat characters of indented lines.
     */
    public function testWordWrapIndentedText(): void
    {
        $result = Text::wordWrap('  hello world', 8);
        $this->assertSame("hello\nworld", $result);

        $text = "Options:\n    --verbose Enable verbose output for the command";
        $result = Text::wordWrap($text, 30);
        $this->assertSame("Options:\n--verbose Enable verbose\noutput for the command", $result);
    }

    /**
     * test wrap method.
     */
    public function testWrap(): void
    {
        $text = 'This is the song that never ends. This is the song that never ends. This is the song that never ends.';
        $result = Text::wrap($text, 33);
        $expected = <<<TEXT
            This is the song that never ends.
            This is the song that never ends.
            This is the song that never ends.
            TEXT;
        $this->assertTextEquals($expected, $result, 'Text not wrapped.');

        $result = Text::wrap($text, ['width' => 20, 'wordWrap' => false]);
        $expected =
            'This is the song th'
            . "\n"
            . 'at never ends. This'
            . "\n"
            . ' is the song that n'
            . "\n"
            . 'ever ends. This is '
            . "\n"
            . 'the song that never'
            . "\n"
            . ' ends.';
        $this->assertTextEquals($expected, $result, 'Text not wrapped.');
    }

    /**
     * test wrap() indenting
     */
    public function testWrapIndent(): void
    {
        $text = 'This is the song that never ends. This is the song that never ends. This is the song that never ends.';
        $result = Text::wrap($text, ['width' => 33, 'indent' => "\t", 'indentAt' => 1]);
        $expected = <<<TEXT
            This is the song that never ends.
            \tThis is the song that never ends.
            \tThis is the song that never ends.
            TEXT;
        $this->assertTextEquals($expected, $result);
    }

    /**
     * test wrapBlock() identical to wrap()
     */
    public function testWrapBlockIndenticalToWrap(): void
    {
        $text = 'This is the song that never ends. This is the song that never ends. This is the song that never ends.';
        $result = Text::wrapBlock($text, 33);
        $expected = Text::wrap($text, 33);
        $this->assertTextEquals($expected, $result);

        $result = Text::wrapBlock($text, ['width' => 33, 'indentAt' => 0]);
        $expected = Text::wrap($text, ['width' => 33, 'indentAt' => 0]);
        $this->assertTextEquals($expected, $result);
    }

    /**
     * test wrapBlock() indenting from first line
     */
    public function testWrapBlockWithIndentAt0(): void
    {
        $text = 'This is the song that never ends. This is the song that never ends. This is the song that never ends.';
        $result = Text::wrapBlock($text, ['width' => 33, 'indent' => "\t", 'indentAt' => 0]);
        $expected = <<<TEXT
            \tThis is the song that never
            \tends. This is the song that
            \tnever ends. This is the song
            \tthat never ends.
            TEXT;
        $this->assertTextEquals($expected, $result);
    }

    /**
     * test wrapBlock() indenting from second line
     */
    public function testWrapBlockWithIndentAt1(): void
    {
        $text = 'This is the song that never ends. This is the song that never ends. This is the song that never ends.';
        $result = Text::wrapBlock($text, ['width' => 33, 'indent' => "\t", 'indentAt' => 1]);
        $expected = <<<TEXT
            This is the song that never ends.
            \tThis is the song that never
            \tends. This is the song that
            \tnever ends.
            TEXT;
        $this->assertTextEquals($expected, $result);
    }

    /**
     * test wrapBlock() indenting with multibyte caracters
     */
    public function testWrapBlockIndentWithMultibyte(): void
    {
        $text = 'This is the song that never ends. 这是永远不会结束的歌曲。 This is the song that never ends.';
        $result = Text::wrapBlock($text, ['width' => 33, 'indent' => ' → ', 'indentAt' => 1]);
        $expected = <<<TEXT
            This is the song that never ends.
             → 这是永远不会结束的歌曲。 This is the song
             → that never ends.
            TEXT;
        $this->assertTextEquals($expected, $result);
    }

    /**
     * test isMultibyte() checking multibyte characters
     */
    public function testIsMultibyteString(): void
    {
        $text = 'This is a test string without multi-bytes';
        $result = Text::isMultibyte($text);
        $this->assertFalse($result);

        $text = 'This is a test string with multi-bytes 这是永远不会结束的歌曲';
        $result = Text::isMultibyte($text);
        $this->assertTrue($result);
    }

    /**
     * testTruncate method
     */
    public function testTruncate(): void
    {
        $text1 = 'The quick brown fox jumps over the lazy dog';
        $text2 = 'Heiz&ouml;lr&uuml;cksto&szlig;abd&auml;mpfung';
        $text3 = '<b>&copy; 2005-2007, Cake Software Foundation, Inc.</b><br />written by Alexander Wegener';
        $text4 = '<IMG src="mypic.jpg"> This image tag is not XHTML conform!<br><hr/><b>But the following image tag should be conform <img src="mypic.jpg" alt="Me, myself and I" /></b><br />Great, or?';
        $text5 = '0<b>1<i>2<span class="myclass">3</span>4<u>5</u>6</i>7</b>8<b>9</b>0';
        $text6 = "<p><strong>Extra dates have been announced for this year's tour.</strong></p><p>Tickets for the new shows in</p>";
        $text7 = 'El moño está en el lugar correcto. Eso fue lo que dijo la niña, ¿habrá dicho la verdad?';
        $text8 = 'Vive la R' . chr(195) . chr(169) . 'publique de France';
        $text9 = 'НОПРСТУФХЦЧШЩЪЫЬЭЮЯабвгдежзийклмнопрстуфхцчшщъыь';
        $text10 = 'http://example.com/something/foo:bar';

        $this->assertSame('H…', $this->Text->truncate('Hello', 2));
        $this->assertSame('Hel…', $this->Text->truncate('Hello', 3, ['exact' => false]));
        $this->assertSame('The quick brow…', $this->Text->truncate($text1, 15));
        $this->assertSame('The quick…', $this->Text->truncate($text1, 15, ['exact' => false]));
        $this->assertSame('The quick brown fox jumps over the lazy dog', $this->Text->truncate($text1, 100));
        $this->assertSame('Heiz&ouml…', $this->Text->truncate($text2, 10));
        $this->assertSame('Heiz&ouml;…', $this->Text->truncate($text2, 10, ['exact' => false]));
        $this->assertSame('<b>&copy; 2005-2007…', $this->Text->truncate($text3, 20));
        $this->assertSame('<IMG src="mypi…', $this->Text->truncate($text4, 15));
        $this->assertSame('0<b>1<', $this->Text->truncate($text5, 6, ['ellipsis' => '']));
        $this->assertSame("The quick brow\xe2\x80\xa6", $this->Text->truncate($text1, 15, ['html' => true]));
        $this->assertSame("The quick\xe2\x80\xa6", $this->Text->truncate($text1, 15, [
            'exact' => false,
            'html' => true,
        ]));
        $this->assertSame("Heiz&ouml;lr&uuml;c\xe2\x80\xa6", $this->Text->truncate($text2, 10, ['html' => true]));
        $this->assertSame("Heiz&ouml;lr&uuml;ck\xe2\x80\xa6", $this->Text->truncate($text2, 10, [
            'exact' => false,
            'html' => true,
        ]));
        $this->assertSame("<b>&copy; 2005-2007, Cake S\xe2\x80\xa6</b>", $this->Text->truncate($text3, 20, [
            'html' => true,
        ]));
        $this->assertSame("<IMG src=\"mypic.jpg\"> This image ta\xe2\x80\xa6", $this->Text->truncate($text4, 15, [
            'html' => true,
        ]));
        $this->assertSame("<IMG src=\"mypic.jpg\"> This image tag is not XHTML conform!<br><hr/><b>But the\xe2\x80\xa6</b>", $this->Text->truncate(
            $text4,
            45,
            ['html' => true],
        ));
        $this->assertSame(
            '<IMG src="mypic.jpg"> This image tag is not XHTML conform!<br><hr/><b>But the following image tag should be conform <img src="mypic.jpg" alt="Me, myself and I" /></b><br />Great,'
                . "\xe2\x80\xa6",
            $this->Text->truncate($text4, 90, ['html' => true]),
        );
        $this->assertSame('0<b>1<i>2<span class="myclass">3</span>4<u>5</u></i></b>', $this->Text->truncate($text5, 6, [
            'ellipsis' => '',
            'html' => true,
        ]));
        $this->assertSame($text5, $this->Text->truncate($text5, 20, ['ellipsis' => '', 'html' => true]));
        $this->assertSame("<p><strong>Extra dates have been announced for this year's\xe2\x80\xa6</strong></p>", $this->Text->truncate(
            $text6,
            48,
            ['exact' => false, 'html' => true],
        ));
        $this->assertSame($text7, $this->Text->truncate($text7, 255));
        $this->assertSame('El moño está e…', $this->Text->truncate($text7, 15));
        $this->assertSame('Vive la R' . chr(195) . chr(169) . 'publ…', $this->Text->truncate($text8, 15));
        $this->assertSame('НОПРСТУФХ…', $this->Text->truncate($text9, 10));
        $this->assertSame('http://example.com/something/…', $this->Text->truncate($text10, 30));
        $this->assertSame('1 <b>2...</b>', $this->Text->truncate('1 <b>2 345</b>', 6, [
            'exact' => false,
            'html' => true,
            'ellipsis' => '...',
        ]));
        $this->assertSame('&amp;', $this->Text->truncate('&amp;', 1, ['html' => true]));

        $text = '<p><span style="font-size: medium;"><a>Iamatestwithnospacesandhtml</a></span></p>';
        $result = $this->Text->truncate($text, 10, [
            'ellipsis' => '...',
            'exact' => false,
            'html' => true,
        ]);
        $expected = '<p><span style="font-size: medium;"><a>Iamatestwi...</a></span></p>';
        $this->assertSame($expected, $result);

        $text = "<style>text-align: center;</style><script>console.log('test');</script><p>The quick brown fox jumps over the lazy dog</p>";
        $expected = "<style>text-align: center;</style><script>console.log('test');</script><p>The qu...</p>";
        $result = $this->Text->truncate($text, 9, ['html' => true, 'ellipsis' => '...']);
        $this->assertSame($expected, $result);
    }

    /**
     * Test truncate() method with both exact and html.
     */
    public function testTruncateExactHtml(): void
    {
        $text = '<a href="http://example.org">hello</a> world';
        $expected = '<a href="http://example.org">hell..</a>';
        $result = Text::truncate($text, 6, [
            'ellipsis' => '..',
            'exact' => true,
            'html' => true,
        ]);
        $this->assertSame($expected, $result);

        $expected = '<a href="http://example.org">hello..</a>';
        $result = Text::truncate($text, 6, [
            'ellipsis' => '..',
            'exact' => false,
            'html' => true,
        ]);
        $this->assertSame($expected, $result);
    }

    /**
     * testTruncate method with non utf8 sites
     */
    public function testTruncateLegacy(): void
    {
        mb_internal_encoding('ISO-8859-1');
        $text = '<b>&copy; 2005-2007, Cake Software Foundation, Inc.</b><br />written by Alexander Wegener';
        $result = $this->Text->truncate($text, 31, [
            'html' => true,
            'exact' => false,
        ]);
        $expected = '<b>&copy; 2005-2007, Cake Software…</b>';
        $this->assertSame($expected, $result);

        $result = $this->Text->truncate($text, 31, [
            'html' => true,
            'exact' => true,
        ]);
        $expected = '<b>&copy; 2005-2007, Cake Software F…</b>';
        $this->assertSame($expected, $result);
    }

    /**
     * Test truncate() method with trimWidth
     */
    public function testTruncateTrimWidth(): void
    {
        $text = 'The quick brown fox jumps over the lazy dog';
        $this->assertSame('The quick brown...', Text::truncate($text, 18, ['ellipsis' => '...', 'trimWidth' => false]));
        $this->assertSame('The quick brown...', Text::truncate($text, 18, ['ellipsis' => '...', 'trimWidth' => true]));

        $text = 'はしこい茶色の狐はのろまな犬を飛び越える';
        $this->assertSame('はしこい茶色の狐はのろまな犬を...', Text::truncate($text, 18, [
            'ellipsis' => '...',
            'trimWidth' => false,
        ]));
        $this->assertSame('はしこい茶色の...', Text::truncate($text, 18, ['ellipsis' => '...', 'trimWidth' => true]));

        $text = 'はしこい茶色の狐 - The quick brown fox';
        $this->assertSame('はしこい茶色の狐 - The quick bro...', Text::truncate($text, 27, [
            'ellipsis' => '...',
            'trimWidth' => false,
        ]));
        $this->assertSame('はしこい茶色の狐 - The q...', Text::truncate($text, 27, [
            'ellipsis' => '...',
            'trimWidth' => true,
        ]));
        $this->assertSame('はしこい茶色の狐 - The...', Text::truncate($text, 27, [
            'ellipsis' => '...',
            'trimWidth' => true,
            'exact' => false,
        ]));

        $text = '<p>はしこい<font color="brown">茶色</font>の狐はのろまな犬を飛び越える</p>';
        $this->assertSame('<p>はしこい<font color="brown">茶色</font>の狐はのろまな犬を...</p>', Text::truncate(
            $text,
            18,
            ['ellipsis' => '...', 'trimWidth' => false, 'html' => true],
        ));
        $this->assertSame('<p>はしこい<font color="brown">茶色</font>の...</p>', Text::truncate($text, 18, [
            'ellipsis' => '...',
            'trimWidth' => true,
            'html' => true,
        ]));

        $text = <<<HTML_WRAP
            <IMG src="mypic.jpg">このimageタグはXHTMLに準拠していない！<br>
            <hr/><b>でも次のimageタグは準拠しているはず <img src="mypic.jpg" alt="私の、私自身そして私" /></b><br />
            素晴らしい、でしょ?
            HTML_WRAP;
        $this->assertSame("<IMG src=\"mypic.jpg\">このimageタグはXHTMLに準拠していない！<br>\n<hr/><b>でも次の…</b>", Text::truncate(
            $text,
            30,
            ['html' => true],
        ));
        $this->assertSame('<IMG src="mypic.jpg">このimageタグはXHTMLに準拠し…', Text::truncate($text, 30, [
            'html' => true,
            'trimWidth' => true,
        ]));
    }

    /**
     * testTail method
     */
    public function testTail(): void
    {
        $text1 = 'The quick brown fox jumps over the lazy dog';
        $text2 = 'Heiz&ouml;lr&uuml;cksto&szlig;abd&auml;mpfung';
        $text3 = 'El moño está en el lugar correcto. Eso fue lo que dijo la niña, ¿habrá dicho la verdad?';
        $text4 = 'Vive la R' . chr(195) . chr(169) . 'publique de France';
        $text5 = 'НОПРСТУФХЦЧШЩЪЫЬЭЮЯабвгдежзийклмнопрстуфхцчшщъыь';

        $result = $this->Text->tail($text1, 13);
        $this->assertSame('…the lazy dog', $result);

        $result = $this->Text->tail($text1, 13, ['exact' => false]);
        $this->assertSame('…lazy dog', $result);

        $result = $this->Text->tail($text1, 100);
        $this->assertSame('The quick brown fox jumps over the lazy dog', $result);

        $result = $this->Text->tail($text2, 10);
        $this->assertSame('…ml;mpfung', $result);

        $result = $this->Text->tail($text2, 10, ['exact' => false]);
        $this->assertSame('…', $result);

        $result = $this->Text->tail($text3, 255);
        $this->assertSame($text3, $result);

        $result = $this->Text->tail($text3, 21);
        $this->assertSame('…brá dicho la verdad?', $result);

        $result = $this->Text->tail($text4, 25);
        $this->assertSame('… la R' . chr(195) . chr(169) . 'publique de France', $result);

        $result = $this->Text->tail($text5, 10);
        $this->assertSame('…фхцчшщъыь', $result);

        $result = $this->Text->tail($text5, 6, ['ellipsis' => '']);
        $this->assertSame('чшщъыь', $result);
    }

    /**
     * Tests highlight() method.
     */
    public function testHighlight(): void
    {
        $text = 'This is a test text';
        $phrases = ['This', 'text'];
        $result = $this->Text->highlight($text, $phrases, ['format' => '<b>\1</b>']);
        $expected = '<b>This</b> is a test <b>text</b>';
        $this->assertSame($expected, $result);

        $phrases = ['is', 'text'];
        $result = $this->Text->highlight($text, $phrases, ['format' => '<b>\1</b>', 'regex' => "|\b%s\b|iu"]);
        $expected = 'This <b>is</b> a test <b>text</b>';
        $this->assertSame($expected, $result);

        $text = 'This is a test text';
        $phrases = '';
        $result = $this->Text->highlight($text, $phrases, ['format' => '<b>\1</b>']);
        $this->assertSame($text, $result);

        $text = 'This is a (test) text';
        $phrases = '(test';
        $result = $this->Text->highlight($text, $phrases, ['format' => '<b>\1</b>']);
        $this->assertSame('This is a <b>(test</b>) text', $result);

        $text = 'Ich saß in einem Café am Übergang';
        $expected = 'Ich <b>saß</b> in einem <b>Café</b> am <b>Übergang</b>';
        $phrases = ['saß', 'café', 'übergang'];
        $result = $this->Text->highlight($text, $phrases, ['format' => '<b>\1</b>']);
        $this->assertSame($expected, $result);
    }

    /**
     * Tests highlight() method with limit.
     */
    public function testHighlightLimit(): void
    {
        $text = 'This is a test text with some more text';
        $phrases = ['This', 'text'];
        $result = $this->Text->highlight($text, $phrases, ['format' => '<b>\1</b>']);
        $expected = '<b>This</b> is a test <b>text</b> with some more <b>text</b>';
        $this->assertSame($expected, $result);

        $result = $this->Text->highlight($text, $phrases, ['format' => '<b>\1</b>', 'limit' => 1]);
        $expected = '<b>This</b> is a test <b>text</b> with some more text';
        $this->assertSame($expected, $result);
    }

    /**
     * Test that truncate() closes the elements it leaves open, and only those.
     */
    #[DataProvider('truncateHtmlOpenTagsProvider')]
    public function testTruncateHtmlOpenTags(string $text, string $expected): void
    {
        $this->assertSame($expected, $this->Text->truncate($text, 8, ['html' => true]));
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function truncateHtmlOpenTagsProvider(): array
    {
        return [
            'name containing br' => [
                '<p>The <abbr title="x">HyperText</abbr></p>',
                '<p>The <abbr title="x">Hyp…</abbr></p>',
            ],
            'name containing area' => ['<textarea>hello world</textarea>', '<textarea>hello w…</textarea>'],
            'name containing frame' => ['<iframe>hello world</iframe>', '<iframe>hello w…</iframe>'],
            'custom element' => ['<my-element>hello world</my-element>', '<my-element>hello w…</my-element>'],
            'closed custom element' => ['<my-element>hello</my-element> world', '<my-element>hello</my-element> w…'],
            'void elements' => [
                '<p><img src="a"><BR><wbr><embed src="b">hello world</p>',
                '<p><img src="a"><BR><wbr><embed src="b">hello w…</p>',
            ],
            'void elements of media' => [
                '<video><source src="a"><track src="b">hello world</video>',
                '<video><source src="a"><track src="b">hello w…</video>',
            ],
        ];
    }

    /**
     * testHighlightHtml method
     */
    public function testHighlightHtml(): void
    {
        $text1 = '<p>strongbow isn&rsquo;t real cider</p>';
        $text2 = '<p>strongbow <strong>isn&rsquo;t</strong> real cider</p>';
        $text3 = '<img src="what-a-strong-mouse.png" alt="What a strong mouse!" />';
        $text4 = 'What a strong mouse: <img src="what-a-strong-mouse.png" alt="What a strong mouse!" />';
        $options = ['format' => '<b>\1</b>', 'html' => true];

        $expected = '<p><b>strong</b>bow isn&rsquo;t real cider</p>';
        $this->assertSame($expected, $this->Text->highlight($text1, 'strong', $options));

        $expected = '<p><b>strong</b>bow <strong>isn&rsquo;t</strong> real cider</p>';
        $this->assertSame($expected, $this->Text->highlight($text2, 'strong', $options));

        $this->assertSame($text3, $this->Text->highlight($text3, 'strong', $options));

        $this->assertSame($text3, $this->Text->highlight($text3, ['strong', 'what'], $options));

        $expected = '<b>What</b> a <b>strong</b> mouse: <img src="what-a-strong-mouse.png" alt="What a strong mouse!" />';
        $this->assertSame($expected, $this->Text->highlight($text4, ['strong', 'what'], $options));
    }

    /**
     * testHighlightMulti method
     */
    public function testHighlightMulti(): void
    {
        $text = 'This is a test text';
        $phrases = ['This', 'text'];
        $result = $this->Text->highlight($text, $phrases, ['format' => ['<b>\1</b>', '<em>\1</em>']]);
        $expected = '<b>This</b> is a test <em>text</em>';
        $this->assertSame($expected, $result);
    }

    /**
     * testHighlightCaseInsensitivity method
     */
    public function testHighlightCaseInsensitivity(): void
    {
        $text = 'This is a Test text';
        $expected = 'This is a <b>Test</b> text';

        $result = $this->Text->highlight($text, 'test', ['format' => '<b>\1</b>']);
        $this->assertSame($expected, $result);

        $result = $this->Text->highlight($text, ['test'], ['format' => '<b>\1</b>']);
        $this->assertSame($expected, $result);
    }

    /**
     * testExcerpt method
     */
    public function testExcerpt(): void
    {
        $text = 'This is a phrase with test text to play with';

        $expected = '...ase with test text to ...';
        $result = $this->Text->excerpt($text, 'test', 9, '...');
        $this->assertSame($expected, $result);

        $expected = 'This is a...';
        $result = $this->Text->excerpt($text, 'not_found', 9, '...');
        $this->assertSame($expected, $result);

        $expected = 'This is a phras...';
        $result = $this->Text->excerpt($text, '', 9, '...');
        $this->assertSame($expected, $result);

        $expected = $text;
        $result = $this->Text->excerpt($text, '', 200, '...');
        $this->assertSame($expected, $result);

        $expected = '...a phrase w...';
        $result = $this->Text->excerpt($text, 'phrase', 2, '...');
        $this->assertSame($expected, $result);

        $phrase = 'This is a phrase with test text';
        $expected = $text;
        $result = $this->Text->excerpt($text, $phrase, 13, '...');
        $this->assertSame($expected, $result);

        $text = 'aaaaaaaaaaaaaaaaaaaaaaaabbbbbbbbaaaaaaaaaaaaaaaaaaaaaaaa';
        $phrase = 'bbbbbbbb';
        $result = $this->Text->excerpt($text, $phrase, 10);
        $expected = '…aaaaaaaaaabbbbbbbbaaaaaaaaaa…';
        $this->assertSame($expected, $result);
    }

    /**
     * testExcerptCaseInsensitivity method
     */
    public function testExcerptCaseInsensitivity(): void
    {
        $text = 'This is a phrase with test text to play with';

        $expected = '...ase with test text to ...';
        $result = $this->Text->excerpt($text, 'TEST', 9, '...');
        $this->assertSame($expected, $result);

        $expected = 'This is a...';
        $result = $this->Text->excerpt($text, 'NOT_FOUND', 9, '...');
        $this->assertSame($expected, $result);
    }

    /**
     * testListGeneration method
     */
    public function testListGeneration(): void
    {
        $result = $this->Text->toList([]);
        $this->assertSame('', $result);

        $result = $this->Text->toList(['One']);
        $this->assertSame('One', $result);

        $result = $this->Text->toList(['Larry', 'Curly', 'Moe']);
        $this->assertSame('Larry, Curly and Moe', $result);

        $result = $this->Text->toList(['Dusty', 'Lucky', 'Ned'], 'y');
        $this->assertSame('Dusty, Lucky y Ned', $result);

        $result = $this->Text->toList([1 => 'Dusty', 2 => 'Lucky', 3 => 'Ned'], 'y');
        $this->assertSame('Dusty, Lucky y Ned', $result);

        $result = $this->Text->toList([1 => 'Dusty', 2 => 'Lucky', 3 => 'Ned'], 'and', ' + ');
        $this->assertSame('Dusty + Lucky and Ned', $result);

        $result = $this->Text->toList(['name1' => 'Dusty', 'name2' => 'Lucky']);
        $this->assertSame('Dusty and Lucky', $result);

        $result = $this->Text->toList(['test_0' => 'banana', 'test_1' => 'apple', 'test_2' => 'lemon']);
        $this->assertSame('banana, apple and lemon', $result);
    }

    /**
     * testUtf8 method
     */
    public function testUtf8(): void
    {
        $string = '!"#$%&\'()*+,-./0123456789:;<=>?@ABCDEFGHIJKLMNOPQRSTUVWXYZ[\]^_`abcdefghijklmnopqrstuvwxyz{|}~';
        $result = Text::utf8($string);
        $expected = range(33, 126);
        $this->assertSame($expected, $result);

        $string = '¡¢£¤¥¦§¨©ª«¬­®¯°±²³´µ¶·¸¹º»¼½¾¿ÀÁÂÃÄÅÆÇÈ';
        $result = Text::utf8($string);
        $expected = range(161, 200);
        $this->assertSame($expected, $result);

        $string = 'ÉÊËÌÍÎÏÐÑÒÓÔÕÖ×ØÙÚÛÜÝÞßàáâãäåæçèéêëìíîïðñòóôõö÷øùúûüýþÿĀāĂăĄąĆćĈĉĊċČčĎďĐđĒēĔĕĖėĘęĚěĜĝĞğĠġĢģĤĥĦħĨĩĪīĬ';
        $result = Text::utf8($string);
        $expected = range(201, 300);
        $this->assertSame($expected, $result);

        $string = 'ĭĮįİıĲĳĴĵĶķĸĹĺĻļĽľĿŀŁłŃńŅņŇňŉŊŋŌōŎŏŐőŒœŔŕŖŗŘřŚśŜŝŞşŠšŢţŤťŦŧŨũŪūŬŭŮůŰűŲųŴŵŶŷŸŹźŻżŽžſƀƁƂƃƄƅƆƇƈƉƊƋƌƍƎƏƐ';
        $result = Text::utf8($string);
        $expected = range(301, 400);
        $this->assertSame($expected, $result);

        $string = 'ƑƒƓƔƕƖƗƘƙƚƛƜƝƞƟƠơƢƣƤƥƦƧƨƩƪƫƬƭƮƯưƱƲƳƴƵƶƷƸƹƺƻƼƽƾƿǀǁǂǃǄǅǆǇǈǉǊǋǌǍǎǏǐǑǒǓǔǕǖǗǘǙǚǛǜǝǞǟǠǡǢǣǤǥǦǧǨǩǪǫǬǭǮǯǰǱǲǳǴ';
        $result = Text::utf8($string);
        $expected = range(401, 500);
        $this->assertSame($expected, $result);

        $string = 'əɚɛɜɝɞɟɠɡɢɣɤɥɦɧɨɩɪɫɬɭɮɯɰɱɲɳɴɵɶɷɸɹɺɻɼɽɾɿʀʁʂʃʄʅʆʇʈʉʊʋʌʍʎʏʐʑʒʓʔʕʖʗʘʙʚʛʜʝʞʟʠʡʢʣʤʥʦʧʨʩʪʫʬʭʮʯʰʱʲʳʴʵʶʷʸʹʺʻʼ';
        $result = Text::utf8($string);
        $expected = range(601, 700);
        $this->assertSame($expected, $result);

        $string = 'ЀЁЂЃЄЅІЇЈЉЊЋЌЍЎЏАБВГДЕЖЗИЙКЛ';
        $result = Text::utf8($string);
        $expected = range(1024, 1051);
        $this->assertSame($expected, $result);

        $string = 'МНОПРСТУФХЦЧШЩЪЫЬЭЮЯабвгдежзийклмнопрстуфхцчшщъыь';
        $result = Text::utf8($string);
        $expected = range(1052, 1100);
        $this->assertSame($expected, $result);

        $string = 'չպջռսվտ';
        $result = Text::utf8($string);
        $expected = [1401, 1402, 1403, 1404, 1405, 1406, 1407];
        $this->assertSame($expected, $result);

        $string = 'فقكلمنهوىيًٌٍَُ';
        $result = Text::utf8($string);
        $expected = [1601, 1602, 1603, 1604, 1605, 1606, 1607, 1608, 1609, 1610, 1611, 1612, 1613, 1614, 1615];
        $this->assertSame($expected, $result);

        $string = '✰✱✲✳✴✵✶✷✸✹✺✻✼✽✾✿❀❁❂❃❄❅❆❇❈❉❊❋❌❍❎❏❐❑❒❓❔❕❖❗❘❙❚❛❜❝❞';
        $result = Text::utf8($string);
        $expected = range(10032, 10078);
        $this->assertSame($expected, $result);

        $string = '⺀⺁⺂⺃⺄⺅⺆⺇⺈⺉⺊⺋⺌⺍⺎⺏⺐⺑⺒⺓⺔⺕⺖⺗⺘⺙⺛⺜⺝⺞⺟⺠⺡⺢⺣⺤⺥⺦⺧⺨⺩⺪⺫⺬⺭⺮⺯⺰⺱⺲⺳⺴⺵⺶⺷⺸⺹⺺⺻⺼⺽⺾⺿⻀⻁⻂⻃⻄⻅⻆⻇⻈⻉⻊⻋⻌⻍⻎⻏⻐⻑⻒⻓⻔⻕⻖⻗⻘⻙⻚⻛⻜⻝⻞⻟⻠';
        $result = Text::utf8($string);
        $expected = [
            11904,
            11905,
            11906,
            11907,
            11908,
            11909,
            11910,
            11911,
            11912,
            11913,
            11914,
            11915,
            11916,
            11917,
            11918,
            11919,
            11920,
            11921,
            11922,
            11923,
            11924,
            11925,
            11926,
            11927,
            11928,
            11929,
            11931,
            11932,
            11933,
            11934,
            11935,
            11936,
            11937,
            11938,
            11939,
            11940,
            11941,
            11942,
            11943,
            11944,
            11945,
            11946,
            11947,
            11948,
            11949,
            11950,
            11951,
            11952,
            11953,
            11954,
            11955,
            11956,
            11957,
            11958,
            11959,
            11960,
            11961,
            11962,
            11963,
            11964,
            11965,
            11966,
            11967,
            11968,
            11969,
            11970,
            11971,
            11972,
            11973,
            11974,
            11975,
            11976,
            11977,
            11978,
            11979,
            11980,
            11981,
            11982,
            11983,
            11984,
            11985,
            11986,
            11987,
            11988,
            11989,
            11990,
            11991,
            11992,
            11993,
            11994,
            11995,
            11996,
            11997,
            11998,
            11999,
            12000,
        ];
        $this->assertSame($expected, $result);

        $string = '⽅⽆⽇⽈⽉⽊⽋⽌⽍⽎⽏⽐⽑⽒⽓⽔⽕⽖⽗⽘⽙⽚⽛⽜⽝⽞⽟⽠⽡⽢⽣⽤⽥⽦⽧⽨⽩⽪⽫⽬⽭⽮⽯⽰⽱⽲⽳⽴⽵⽶⽷⽸⽹⽺⽻⽼⽽⽾⽿';
        $result = Text::utf8($string);
        $expected = range(12101, 12159);
        $this->assertSame($expected, $result);

        $string = '눡눢눣눤눥눦눧눨눩눪눫눬눭눮눯눰눱눲눳눴눵눶눷눸눹눺눻눼눽눾눿뉀뉁뉂뉃뉄뉅뉆뉇뉈뉉뉊뉋뉌뉍뉎뉏뉐뉑뉒뉓뉔뉕뉖뉗뉘뉙뉚뉛뉜뉝뉞뉟뉠뉡뉢뉣뉤뉥뉦뉧뉨뉩뉪뉫뉬뉭뉮뉯뉰뉱뉲뉳뉴뉵뉶뉷뉸뉹뉺뉻뉼뉽뉾뉿늀늁늂늃늄';
        $result = Text::utf8($string);
        $expected = range(45601, 45700);
        $this->assertSame($expected, $result);

        $string = 'ﹰﹱﹲﹳﹴ﹵ﹶﹷﹸﹹﹺﹻﹼﹽﹾﹿﺀﺁﺂﺃﺄﺅﺆﺇﺈﺉﺊﺋﺌﺍﺎﺏﺐﺑﺒﺓﺔﺕﺖﺗﺘﺙﺚﺛﺜﺝﺞﺟﺠﺡﺢﺣﺤﺥﺦﺧﺨﺩﺪﺫﺬﺭﺮﺯﺰ';
        $result = Text::utf8($string);
        $expected = range(65136, 65200);
        $this->assertSame($expected, $result);

        $string = 'ﺱﺲﺳﺴﺵﺶﺷﺸﺹﺺﺻﺼﺽﺾﺿﻀﻁﻂﻃﻄﻅﻆﻇﻈﻉﻊﻋﻌﻍﻎﻏﻐﻑﻒﻓﻔﻕﻖﻗﻘﻙﻚﻛﻜﻝﻞﻟﻠﻡﻢﻣﻤﻥﻦﻧﻨﻩﻪﻫﻬﻭﻮﻯﻰﻱﻲﻳﻴﻵﻶﻷﻸﻹﻺﻻﻼ';
        $result = Text::utf8($string);
        $expected = range(65201, 65276);
        $this->assertSame($expected, $result);

        $string = 'ａｂｃｄｅｆｇｈｉｊｋｌｍｎｏｐｑｒｓｔｕｖｗｘｙｚ';
        $result = Text::utf8($string);
        $expected = range(65345, 65370);
        $this->assertSame($expected, $result);

        $string = '｡｢｣､･ｦｧｨｩｪｫｬｭｮｯｰｱｲｳｴｵｶｷｸ';
        $result = Text::utf8($string);
        $expected = range(65377, 65400);
        $this->assertSame($expected, $result);

        $string = 'ｹｺｻｼｽｾｿﾀﾁﾂﾃﾄﾅﾆﾇﾈﾉﾊﾋﾌﾍﾎﾏﾐﾑﾒﾓﾔﾕﾖﾗﾘﾙﾚﾛﾜﾝﾞ';
        $result = Text::utf8($string);
        $expected = range(65401, 65438);
        $this->assertSame($expected, $result);

        $string = 'Ĥēĺļŏ, Ŵőřļď!';
        $result = Text::utf8($string);
        $expected = [292, 275, 314, 316, 335, 44, 32, 372, 337, 345, 316, 271, 33];
        $this->assertSame($expected, $result);

        $string = 'Hello, World!';
        $result = Text::utf8($string);
        $expected = [72, 101, 108, 108, 111, 44, 32, 87, 111, 114, 108, 100, 33];
        $this->assertSame($expected, $result);

        $string = '¨';
        $result = Text::utf8($string);
        $expected = [168];
        $this->assertSame($expected, $result);

        $string = '¿';
        $result = Text::utf8($string);
        $expected = [191];
        $this->assertSame($expected, $result);

        $string = 'čini';
        $result = Text::utf8($string);
        $expected = [269, 105, 110, 105];
        $this->assertSame($expected, $result);

        $string = 'moći';
        $result = Text::utf8($string);
        $expected = [109, 111, 263, 105];
        $this->assertSame($expected, $result);

        $string = 'državni';
        $result = Text::utf8($string);
        $expected = [100, 114, 382, 97, 118, 110, 105];
        $this->assertSame($expected, $result);

        $string = '把百度设为首页';
        $result = Text::utf8($string);
        $expected = [25226, 30334, 24230, 35774, 20026, 39318, 39029];
        $this->assertSame($expected, $result);

        $string = '一二三周永龍';
        $result = Text::utf8($string);
        $expected = [19968, 20108, 19977, 21608, 27704, 40845];
        $this->assertSame($expected, $result);

        $string = 'ԀԂԄԆԈԊԌԎԐԒ';
        $result = Text::utf8($string);
        $expected = [1280, 1282, 1284, 1286, 1288, 1290, 1292, 1294, 1296, 1298];
        $this->assertSame($expected, $result);

        $string = 'ԁԃԅԇԉԋԍԏԐԒ';
        $result = Text::utf8($string);
        $expected = [1281, 1283, 1285, 1287, 1289, 1291, 1293, 1295, 1296, 1298];
        $this->assertSame($expected, $result);

        $string = 'ԱԲԳԴԵԶԷԸԹԺԻԼԽԾԿՀՁՂՃՄՅՆՇՈՉՊՋՌՍՎՏՐՑՒՓՔՕՖև';
        $result = Text::utf8($string);
        $expected = [
            1329,
            1330,
            1331,
            1332,
            1333,
            1334,
            1335,
            1336,
            1337,
            1338,
            1339,
            1340,
            1341,
            1342,
            1343,
            1344,
            1345,
            1346,
            1347,
            1348,
            1349,
            1350,
            1351,
            1352,
            1353,
            1354,
            1355,
            1356,
            1357,
            1358,
            1359,
            1360,
            1361,
            1362,
            1363,
            1364,
            1365,
            1366,
            1415,
        ];
        $this->assertSame($expected, $result);

        $string = 'աբգդեզէըթժիլխծկհձղճմյնշոչպջռսվտրցւփքօֆև';
        $result = Text::utf8($string);
        $expected = range(1377, 1415);
        $this->assertSame($expected, $result);

        $string = 'ႠႡႢႣႤႥႦႧႨႩႪႫႬႭႮႯႰႱႲႳႴႵႶႷႸႹႺႻႼႽႾႿჀჁჂჃჄჅ';
        $result = Text::utf8($string);
        $expected = range(4256, 4293);
        $this->assertSame($expected, $result);

        $string = 'ḀḂḄḆḈḊḌḎḐḒḔḖḘḚḜḞḠḢḤḦḨḪḬḮḰḲḴḶḸḺḼḾṀṂṄṆṈṊṌṎṐṒṔṖṘṚṜṞṠṢṤṦṨṪṬṮṰṲṴṶṸṺṼṾẀẂẄẆẈẊẌẎẐẒẔẖẗẘẙẚẠẢẤẦẨẪẬẮẰẲẴẶẸẺẼẾỀỂỄỆỈỊỌỎỐỒỔỖỘỚỜỞỠỢỤỦỨỪỬỮỰỲỴỶỸ';
        $result = Text::utf8($string);
        $expected = [
            7680,
            7682,
            7684,
            7686,
            7688,
            7690,
            7692,
            7694,
            7696,
            7698,
            7700,
            7702,
            7704,
            7706,
            7708,
            7710,
            7712,
            7714,
            7716,
            7718,
            7720,
            7722,
            7724,
            7726,
            7728,
            7730,
            7732,
            7734,
            7736,
            7738,
            7740,
            7742,
            7744,
            7746,
            7748,
            7750,
            7752,
            7754,
            7756,
            7758,
            7760,
            7762,
            7764,
            7766,
            7768,
            7770,
            7772,
            7774,
            7776,
            7778,
            7780,
            7782,
            7784,
            7786,
            7788,
            7790,
            7792,
            7794,
            7796,
            7798,
            7800,
            7802,
            7804,
            7806,
            7808,
            7810,
            7812,
            7814,
            7816,
            7818,
            7820,
            7822,
            7824,
            7826,
            7828,
            7830,
            7831,
            7832,
            7833,
            7834,
            7840,
            7842,
            7844,
            7846,
            7848,
            7850,
            7852,
            7854,
            7856,
            7858,
            7860,
            7862,
            7864,
            7866,
            7868,
            7870,
            7872,
            7874,
            7876,
            7878,
            7880,
            7882,
            7884,
            7886,
            7888,
            7890,
            7892,
            7894,
            7896,
            7898,
            7900,
            7902,
            7904,
            7906,
            7908,
            7910,
            7912,
            7914,
            7916,
            7918,
            7920,
            7922,
            7924,
            7926,
            7928,
        ];
        $this->assertSame($expected, $result);

        $string = 'ḁḃḅḇḉḋḍḏḑḓḕḗḙḛḝḟḡḣḥḧḩḫḭḯḱḳḵḷḹḻḽḿṁṃṅṇṉṋṍṏṑṓṕṗṙṛṝṟṡṣṥṧṩṫṭṯṱṳṵṷṹṻṽṿẁẃẅẇẉẋẍẏẑẓẕẖẗẘẙẚạảấầẩẫậắằẳẵặẹẻẽếềểễệỉịọỏốồổỗộớờởỡợụủứừửữựỳỵỷỹ';
        $result = Text::utf8($string);
        $expected = [
            7681,
            7683,
            7685,
            7687,
            7689,
            7691,
            7693,
            7695,
            7697,
            7699,
            7701,
            7703,
            7705,
            7707,
            7709,
            7711,
            7713,
            7715,
            7717,
            7719,
            7721,
            7723,
            7725,
            7727,
            7729,
            7731,
            7733,
            7735,
            7737,
            7739,
            7741,
            7743,
            7745,
            7747,
            7749,
            7751,
            7753,
            7755,
            7757,
            7759,
            7761,
            7763,
            7765,
            7767,
            7769,
            7771,
            7773,
            7775,
            7777,
            7779,
            7781,
            7783,
            7785,
            7787,
            7789,
            7791,
            7793,
            7795,
            7797,
            7799,
            7801,
            7803,
            7805,
            7807,
            7809,
            7811,
            7813,
            7815,
            7817,
            7819,
            7821,
            7823,
            7825,
            7827,
            7829,
            7830,
            7831,
            7832,
            7833,
            7834,
            7841,
            7843,
            7845,
            7847,
            7849,
            7851,
            7853,
            7855,
            7857,
            7859,
            7861,
            7863,
            7865,
            7867,
            7869,
            7871,
            7873,
            7875,
            7877,
            7879,
            7881,
            7883,
            7885,
            7887,
            7889,
            7891,
            7893,
            7895,
            7897,
            7899,
            7901,
            7903,
            7905,
            7907,
            7909,
            7911,
            7913,
            7915,
            7917,
            7919,
            7921,
            7923,
            7925,
            7927,
            7929,
        ];
        $this->assertSame($expected, $result);

        $string = 'ΩKÅℲ';
        $result = Text::utf8($string);
        $expected = [8486, 8490, 8491, 8498];
        $this->assertSame($expected, $result);

        $string = 'ωkåⅎ';
        $result = Text::utf8($string);
        $expected = [969, 107, 229, 8526];
        $this->assertSame($expected, $result);

        $string = 'ⅠⅡⅢⅣⅤⅥⅦⅧⅨⅩⅪⅫⅬⅭⅮⅯↃ';
        $result = Text::utf8($string);
        $expected = [
            8544,
            8545,
            8546,
            8547,
            8548,
            8549,
            8550,
            8551,
            8552,
            8553,
            8554,
            8555,
            8556,
            8557,
            8558,
            8559,
            8579,
        ];
        $this->assertSame($expected, $result);

        $string = 'ⅰⅱⅲⅳⅴⅵⅶⅷⅸⅹⅺⅻⅼⅽⅾⅿↄ';
        $result = Text::utf8($string);
        $expected = [
            8560,
            8561,
            8562,
            8563,
            8564,
            8565,
            8566,
            8567,
            8568,
            8569,
            8570,
            8571,
            8572,
            8573,
            8574,
            8575,
            8580,
        ];
        $this->assertSame($expected, $result);

        $string = 'ⒶⒷⒸⒹⒺⒻⒼⒽⒾⒿⓀⓁⓂⓃⓄⓅⓆⓇⓈⓉⓊⓋⓌⓍⓎⓏ';
        $result = Text::utf8($string);
        $expected = range(9398, 9423);
        $this->assertSame($expected, $result);

        $string = 'ⓐⓑⓒⓓⓔⓕⓖⓗⓘⓙⓚⓛⓜⓝⓞⓟⓠⓡⓢⓣⓤⓥⓦⓧⓨⓩ';
        $result = Text::utf8($string);
        $expected = range(9424, 9449);
        $this->assertSame($expected, $result);

        $string = 'ⰀⰁⰂⰃⰄⰅⰆⰇⰈⰉⰊⰋⰌⰍⰎⰏⰐⰑⰒⰓⰔⰕⰖⰗⰘⰙⰚⰛⰜⰝⰞⰟⰠⰡⰢⰣⰤⰥⰦⰧⰨⰩⰪⰫⰬⰭⰮ';
        $result = Text::utf8($string);
        $expected = range(11264, 11310);
        $this->assertSame($expected, $result);

        $string = 'ⰰⰱⰲⰳⰴⰵⰶⰷⰸⰹⰺⰻⰼⰽⰾⰿⱀⱁⱂⱃⱄⱅⱆⱇⱈⱉⱊⱋⱌⱍⱎⱏⱐⱑⱒⱓⱔⱕⱖⱗⱘⱙⱚⱛⱜⱝⱞ';
        $result = Text::utf8($string);
        $expected = range(11312, 11358);
        $this->assertSame($expected, $result);

        $string = 'ⲀⲂⲄⲆⲈⲊⲌⲎⲐⲒⲔⲖⲘⲚⲜⲞⲠⲢⲤⲦⲨⲪⲬⲮⲰⲲⲴⲶⲸⲺⲼⲾⳀⳂⳄⳆⳈⳊⳌⳎⳐⳒⳔⳖⳘⳚⳜⳞⳠⳢ';
        $result = Text::utf8($string);
        $expected = range(11392, 11490, 2);
        $this->assertSame($expected, $result);

        $string = 'ⲁⲃⲅⲇⲉⲋⲍⲏⲑⲓⲕⲗⲙⲛⲝⲟⲡⲣⲥⲧⲩⲫⲭⲯⲱⲳⲵⲷⲹⲻⲽⲿⳁⳃⳅⳇⳉⳋⳍⳏⳑⳓⳕⳗⳙⳛⳝⳟⳡⳣ';
        $result = Text::utf8($string);
        $expected = range(11393, 11491, 2);
        $this->assertSame($expected, $result);

        $string = 'ﬀﬁﬂﬃﬄﬅﬆﬓﬔﬕﬖﬗ';
        $result = Text::utf8($string);
        $expected = [64256, 64257, 64258, 64259, 64260, 64261, 64262, 64275, 64276, 64277, 64278, 64279];
        $this->assertSame($expected, $result);
    }

    /**
     * testAscii method
     */
    public function testAscii(): void
    {
        $input = range(33, 126);
        $result = Text::ascii($input);

        $expected = '!"#$%&\'()*+,-./0123456789:;<=>?@ABCDEFGHIJKLMNOPQRSTUVWXYZ[\]^_`abcdefghijklmnopqrstuvwxyz{|}~';
        $this->assertSame($expected, $result);

        $input = range(161, 200);
        $result = Text::ascii($input);

        $expected = '¡¢£¤¥¦§¨©ª«¬­®¯°±²³´µ¶·¸¹º»¼½¾¿ÀÁÂÃÄÅÆÇÈ';
        $this->assertSame($expected, $result);

        $input = range(201, 300);
        $result = Text::ascii($input);
        $expected = 'ÉÊËÌÍÎÏÐÑÒÓÔÕÖ×ØÙÚÛÜÝÞßàáâãäåæçèéêëìíîïðñòóôõö÷øùúûüýþÿĀāĂăĄąĆćĈĉĊċČčĎďĐđĒēĔĕĖėĘęĚěĜĝĞğĠġĢģĤĥĦħĨĩĪīĬ';
        $this->assertSame($expected, $result);

        $input = range(301, 400);
        $expected = 'ĭĮįİıĲĳĴĵĶķĸĹĺĻļĽľĿŀŁłŃńŅņŇňŉŊŋŌōŎŏŐőŒœŔŕŖŗŘřŚśŜŝŞşŠšŢţŤťŦŧŨũŪūŬŭŮůŰűŲųŴŵŶŷŸŹźŻżŽžſƀƁƂƃƄƅƆƇƈƉƊƋƌƍƎƏƐ';
        $result = Text::ascii($input);
        $this->assertSame($expected, $result);

        $input = range(401, 500);
        $expected = 'ƑƒƓƔƕƖƗƘƙƚƛƜƝƞƟƠơƢƣƤƥƦƧƨƩƪƫƬƭƮƯưƱƲƳƴƵƶƷƸƹƺƻƼƽƾƿǀǁǂǃǄǅǆǇǈǉǊǋǌǍǎǏǐǑǒǓǔǕǖǗǘǙǚǛǜǝǞǟǠǡǢǣǤǥǦǧǨǩǪǫǬǭǮǯǰǱǲǳǴ';
        $result = Text::ascii($input);
        $this->assertSame($expected, $result);

        $input = range(601, 700);
        $expected = 'əɚɛɜɝɞɟɠɡɢɣɤɥɦɧɨɩɪɫɬɭɮɯɰɱɲɳɴɵɶɷɸɹɺɻɼɽɾɿʀʁʂʃʄʅʆʇʈʉʊʋʌʍʎʏʐʑʒʓʔʕʖʗʘʙʚʛʜʝʞʟʠʡʢʣʤʥʦʧʨʩʪʫʬʭʮʯʰʱʲʳʴʵʶʷʸʹʺʻʼ';
        $result = Text::ascii($input);
        $this->assertSame($expected, $result);

        $input = range(1024, 1051);
        $expected = 'ЀЁЂЃЄЅІЇЈЉЊЋЌЍЎЏАБВГДЕЖЗИЙКЛ';
        $result = Text::ascii($input);
        $this->assertSame($expected, $result);

        $input = range(1052, 1100);
        $expected = 'МНОПРСТУФХЦЧШЩЪЫЬЭЮЯабвгдежзийклмнопрстуфхцчшщъыь';
        $result = Text::ascii($input);
        $this->assertSame($expected, $result);

        $input = [1401, 1402, 1403, 1404, 1405, 1406, 1407];
        $expected = 'չպջռսվտ';
        $result = Text::ascii($input);
        $this->assertSame($expected, $result);

        $input = [1601, 1602, 1603, 1604, 1605, 1606, 1607, 1608, 1609, 1610, 1611, 1612, 1613, 1614, 1615];
        $expected = 'فقكلمنهوىيًٌٍَُ';
        $result = Text::ascii($input);
        $this->assertSame($expected, $result);

        $input = range(10032, 10078);
        $expected = '✰✱✲✳✴✵✶✷✸✹✺✻✼✽✾✿❀❁❂❃❄❅❆❇❈❉❊❋❌❍❎❏❐❑❒❓❔❕❖❗❘❙❚❛❜❝❞';
        $result = Text::ascii($input);
        $this->assertSame($expected, $result);

        $input = [
            11904,
            11905,
            11906,
            11907,
            11908,
            11909,
            11910,
            11911,
            11912,
            11913,
            11914,
            11915,
            11916,
            11917,
            11918,
            11919,
            11920,
            11921,
            11922,
            11923,
            11924,
            11925,
            11926,
            11927,
            11928,
            11929,
            11931,
            11932,
            11933,
            11934,
            11935,
            11936,
            11937,
            11938,
            11939,
            11940,
            11941,
            11942,
            11943,
            11944,
            11945,
            11946,
            11947,
            11948,
            11949,
            11950,
            11951,
            11952,
            11953,
            11954,
            11955,
            11956,
            11957,
            11958,
            11959,
            11960,
            11961,
            11962,
            11963,
            11964,
            11965,
            11966,
            11967,
            11968,
            11969,
            11970,
            11971,
            11972,
            11973,
            11974,
            11975,
            11976,
            11977,
            11978,
            11979,
            11980,
            11981,
            11982,
            11983,
            11984,
            11985,
            11986,
            11987,
            11988,
            11989,
            11990,
            11991,
            11992,
            11993,
            11994,
            11995,
            11996,
            11997,
            11998,
            11999,
            12000,
        ];
        $expected = '⺀⺁⺂⺃⺄⺅⺆⺇⺈⺉⺊⺋⺌⺍⺎⺏⺐⺑⺒⺓⺔⺕⺖⺗⺘⺙⺛⺜⺝⺞⺟⺠⺡⺢⺣⺤⺥⺦⺧⺨⺩⺪⺫⺬⺭⺮⺯⺰⺱⺲⺳⺴⺵⺶⺷⺸⺹⺺⺻⺼⺽⺾⺿⻀⻁⻂⻃⻄⻅⻆⻇⻈⻉⻊⻋⻌⻍⻎⻏⻐⻑⻒⻓⻔⻕⻖⻗⻘⻙⻚⻛⻜⻝⻞⻟⻠';
        $result = Text::ascii($input);
        $this->assertSame($expected, $result);

        $input = range(12101, 12159);
        $expected = '⽅⽆⽇⽈⽉⽊⽋⽌⽍⽎⽏⽐⽑⽒⽓⽔⽕⽖⽗⽘⽙⽚⽛⽜⽝⽞⽟⽠⽡⽢⽣⽤⽥⽦⽧⽨⽩⽪⽫⽬⽭⽮⽯⽰⽱⽲⽳⽴⽵⽶⽷⽸⽹⽺⽻⽼⽽⽾⽿';
        $result = Text::ascii($input);
        $this->assertSame($expected, $result);

        $input = range(45601, 45700);
        $expected = '눡눢눣눤눥눦눧눨눩눪눫눬눭눮눯눰눱눲눳눴눵눶눷눸눹눺눻눼눽눾눿뉀뉁뉂뉃뉄뉅뉆뉇뉈뉉뉊뉋뉌뉍뉎뉏뉐뉑뉒뉓뉔뉕뉖뉗뉘뉙뉚뉛뉜뉝뉞뉟뉠뉡뉢뉣뉤뉥뉦뉧뉨뉩뉪뉫뉬뉭뉮뉯뉰뉱뉲뉳뉴뉵뉶뉷뉸뉹뉺뉻뉼뉽뉾뉿늀늁늂늃늄';
        $result = Text::ascii($input);
        $this->assertSame($expected, $result);

        $input = range(65136, 65200);
        $expected = 'ﹰﹱﹲﹳﹴ﹵ﹶﹷﹸﹹﹺﹻﹼﹽﹾﹿﺀﺁﺂﺃﺄﺅﺆﺇﺈﺉﺊﺋﺌﺍﺎﺏﺐﺑﺒﺓﺔﺕﺖﺗﺘﺙﺚﺛﺜﺝﺞﺟﺠﺡﺢﺣﺤﺥﺦﺧﺨﺩﺪﺫﺬﺭﺮﺯﺰ';
        $result = Text::ascii($input);
        $this->assertSame($expected, $result);

        $input = range(65201, 65276);
        $expected = 'ﺱﺲﺳﺴﺵﺶﺷﺸﺹﺺﺻﺼﺽﺾﺿﻀﻁﻂﻃﻄﻅﻆﻇﻈﻉﻊﻋﻌﻍﻎﻏﻐﻑﻒﻓﻔﻕﻖﻗﻘﻙﻚﻛﻜﻝﻞﻟﻠﻡﻢﻣﻤﻥﻦﻧﻨﻩﻪﻫﻬﻭﻮﻯﻰﻱﻲﻳﻴﻵﻶﻷﻸﻹﻺﻻﻼ';
        $result = Text::ascii($input);
        $this->assertSame($expected, $result);

        $input = range(65345, 65370);
        $expected = 'ａｂｃｄｅｆｇｈｉｊｋｌｍｎｏｐｑｒｓｔｕｖｗｘｙｚ';
        $result = Text::ascii($input);
        $this->assertSame($expected, $result);

        $input = range(65377, 65400);
        $expected = '｡｢｣､･ｦｧｨｩｪｫｬｭｮｯｰｱｲｳｴｵｶｷｸ';
        $result = Text::ascii($input);
        $this->assertSame($expected, $result);

        $input = range(65401, 65438);
        $expected = 'ｹｺｻｼｽｾｿﾀﾁﾂﾃﾄﾅﾆﾇﾈﾉﾊﾋﾌﾍﾎﾏﾐﾑﾒﾓﾔﾕﾖﾗﾘﾙﾚﾛﾜﾝﾞ';
        $result = Text::ascii($input);
        $this->assertSame($expected, $result);

        $input = [292, 275, 314, 316, 335, 44, 32, 372, 337, 345, 316, 271, 33];
        $expected = 'Ĥēĺļŏ, Ŵőřļď!';
        $result = Text::ascii($input);
        $this->assertSame($expected, $result);

        $input = [72, 101, 108, 108, 111, 44, 32, 87, 111, 114, 108, 100, 33];
        $expected = 'Hello, World!';
        $result = Text::ascii($input);
        $this->assertSame($expected, $result);

        $input = [168];
        $expected = '¨';
        $result = Text::ascii($input);
        $this->assertSame($expected, $result);

        $input = [191];
        $expected = '¿';
        $result = Text::ascii($input);
        $this->assertSame($expected, $result);

        $input = [269, 105, 110, 105];
        $expected = 'čini';
        $result = Text::ascii($input);
        $this->assertSame($expected, $result);

        $input = [109, 111, 263, 105];
        $expected = 'moći';
        $result = Text::ascii($input);
        $this->assertSame($expected, $result);

        $input = [100, 114, 382, 97, 118, 110, 105];
        $expected = 'državni';
        $result = Text::ascii($input);
        $this->assertSame($expected, $result);

        $input = [25226, 30334, 24230, 35774, 20026, 39318, 39029];
        $expected = '把百度设为首页';
        $result = Text::ascii($input);
        $this->assertSame($expected, $result);

        $input = [19968, 20108, 19977, 21608, 27704, 40845];
        $expected = '一二三周永龍';
        $result = Text::ascii($input);
        $this->assertSame($expected, $result);

        $input = [1280, 1282, 1284, 1286, 1288, 1290, 1292, 1294, 1296, 1298];
        $expected = 'ԀԂԄԆԈԊԌԎԐԒ';
        $result = Text::ascii($input);
        $this->assertSame($expected, $result);

        $input = [1281, 1283, 1285, 1287, 1289, 1291, 1293, 1295, 1296, 1298];
        $expected = 'ԁԃԅԇԉԋԍԏԐԒ';
        $result = Text::ascii($input);
        $this->assertSame($expected, $result);

        $input = [
            1329,
            1330,
            1331,
            1332,
            1333,
            1334,
            1335,
            1336,
            1337,
            1338,
            1339,
            1340,
            1341,
            1342,
            1343,
            1344,
            1345,
            1346,
            1347,
            1348,
            1349,
            1350,
            1351,
            1352,
            1353,
            1354,
            1355,
            1356,
            1357,
            1358,
            1359,
            1360,
            1361,
            1362,
            1363,
            1364,
            1365,
            1366,
            1415,
        ];
        $result = Text::ascii($input);
        $expected = 'ԱԲԳԴԵԶԷԸԹԺԻԼԽԾԿՀՁՂՃՄՅՆՇՈՉՊՋՌՍՎՏՐՑՒՓՔՕՖև';
        $this->assertSame($expected, $result);

        $input = range(1377, 1415);
        $result = Text::ascii($input);
        $expected = 'աբգդեզէըթժիլխծկհձղճմյնշոչպջռսվտրցւփքօֆև';
        $this->assertSame($expected, $result);

        $input = range(4256, 4293);
        $result = Text::ascii($input);
        $expected = 'ႠႡႢႣႤႥႦႧႨႩႪႫႬႭႮႯႰႱႲႳႴႵႶႷႸႹႺႻႼႽႾႿჀჁჂჃჄჅ';
        $this->assertSame($expected, $result);

        $input = [
            7680,
            7682,
            7684,
            7686,
            7688,
            7690,
            7692,
            7694,
            7696,
            7698,
            7700,
            7702,
            7704,
            7706,
            7708,
            7710,
            7712,
            7714,
            7716,
            7718,
            7720,
            7722,
            7724,
            7726,
            7728,
            7730,
            7732,
            7734,
            7736,
            7738,
            7740,
            7742,
            7744,
            7746,
            7748,
            7750,
            7752,
            7754,
            7756,
            7758,
            7760,
            7762,
            7764,
            7766,
            7768,
            7770,
            7772,
            7774,
            7776,
            7778,
            7780,
            7782,
            7784,
            7786,
            7788,
            7790,
            7792,
            7794,
            7796,
            7798,
            7800,
            7802,
            7804,
            7806,
            7808,
            7810,
            7812,
            7814,
            7816,
            7818,
            7820,
            7822,
            7824,
            7826,
            7828,
            7830,
            7831,
            7832,
            7833,
            7834,
            7840,
            7842,
            7844,
            7846,
            7848,
            7850,
            7852,
            7854,
            7856,
            7858,
            7860,
            7862,
            7864,
            7866,
            7868,
            7870,
            7872,
            7874,
            7876,
            7878,
            7880,
            7882,
            7884,
            7886,
            7888,
            7890,
            7892,
            7894,
            7896,
            7898,
            7900,
            7902,
            7904,
            7906,
            7908,
            7910,
            7912,
            7914,
            7916,
            7918,
            7920,
            7922,
            7924,
            7926,
            7928,
        ];
        $result = Text::ascii($input);
        $expected = 'ḀḂḄḆḈḊḌḎḐḒḔḖḘḚḜḞḠḢḤḦḨḪḬḮḰḲḴḶḸḺḼḾṀṂṄṆṈṊṌṎṐṒṔṖṘṚṜṞṠṢṤṦṨṪṬṮṰṲṴṶṸṺṼṾẀẂẄẆẈẊẌẎẐẒẔẖẗẘẙẚẠẢẤẦẨẪẬẮẰẲẴẶẸẺẼẾỀỂỄỆỈỊỌỎỐỒỔỖỘỚỜỞỠỢỤỦỨỪỬỮỰỲỴỶỸ';
        $this->assertSame($expected, $result);

        $input = [
            7681,
            7683,
            7685,
            7687,
            7689,
            7691,
            7693,
            7695,
            7697,
            7699,
            7701,
            7703,
            7705,
            7707,
            7709,
            7711,
            7713,
            7715,
            7717,
            7719,
            7721,
            7723,
            7725,
            7727,
            7729,
            7731,
            7733,
            7735,
            7737,
            7739,
            7741,
            7743,
            7745,
            7747,
            7749,
            7751,
            7753,
            7755,
            7757,
            7759,
            7761,
            7763,
            7765,
            7767,
            7769,
            7771,
            7773,
            7775,
            7777,
            7779,
            7781,
            7783,
            7785,
            7787,
            7789,
            7791,
            7793,
            7795,
            7797,
            7799,
            7801,
            7803,
            7805,
            7807,
            7809,
            7811,
            7813,
            7815,
            7817,
            7819,
            7821,
            7823,
            7825,
            7827,
            7829,
            7830,
            7831,
            7832,
            7833,
            7834,
            7841,
            7843,
            7845,
            7847,
            7849,
            7851,
            7853,
            7855,
            7857,
            7859,
            7861,
            7863,
            7865,
            7867,
            7869,
            7871,
            7873,
            7875,
            7877,
            7879,
            7881,
            7883,
            7885,
            7887,
            7889,
            7891,
            7893,
            7895,
            7897,
            7899,
            7901,
            7903,
            7905,
            7907,
            7909,
            7911,
            7913,
            7915,
            7917,
            7919,
            7921,
            7923,
            7925,
            7927,
            7929,
        ];
        $result = Text::ascii($input);
        $expected = 'ḁḃḅḇḉḋḍḏḑḓḕḗḙḛḝḟḡḣḥḧḩḫḭḯḱḳḵḷḹḻḽḿṁṃṅṇṉṋṍṏṑṓṕṗṙṛṝṟṡṣṥṧṩṫṭṯṱṳṵṷṹṻṽṿẁẃẅẇẉẋẍẏẑẓẕẖẗẘẙẚạảấầẩẫậắằẳẵặẹẻẽếềểễệỉịọỏốồổỗộớờởỡợụủứừửữựỳỵỷỹ';
        $this->assertSame($expected, $result);

        $input = [8486, 8490, 8491, 8498];
        $result = Text::ascii($input);
        $expected = 'ΩKÅℲ';
        $this->assertSame($expected, $result);

        $input = [969, 107, 229, 8526];
        $result = Text::ascii($input);
        $expected = 'ωkåⅎ';
        $this->assertSame($expected, $result);

        $input = [8544, 8545, 8546, 8547, 8548, 8549, 8550, 8551, 8552, 8553, 8554, 8555, 8556, 8557, 8558, 8559, 8579];
        $result = Text::ascii($input);
        $expected = 'ⅠⅡⅢⅣⅤⅥⅦⅧⅨⅩⅪⅫⅬⅭⅮⅯↃ';
        $this->assertSame($expected, $result);

        $input = [8560, 8561, 8562, 8563, 8564, 8565, 8566, 8567, 8568, 8569, 8570, 8571, 8572, 8573, 8574, 8575, 8580];
        $result = Text::ascii($input);
        $expected = 'ⅰⅱⅲⅳⅴⅵⅶⅷⅸⅹⅺⅻⅼⅽⅾⅿↄ';
        $this->assertSame($expected, $result);

        $input = range(9398, 9423);
        $result = Text::ascii($input);
        $expected = 'ⒶⒷⒸⒹⒺⒻⒼⒽⒾⒿⓀⓁⓂⓃⓄⓅⓆⓇⓈⓉⓊⓋⓌⓍⓎⓏ';
        $this->assertSame($expected, $result);

        $input = range(9424, 9449);
        $result = Text::ascii($input);
        $expected = 'ⓐⓑⓒⓓⓔⓕⓖⓗⓘⓙⓚⓛⓜⓝⓞⓟⓠⓡⓢⓣⓤⓥⓦⓧⓨⓩ';
        $this->assertSame($expected, $result);

        $input = range(11264, 11310);
        $result = Text::ascii($input);
        $expected = 'ⰀⰁⰂⰃⰄⰅⰆⰇⰈⰉⰊⰋⰌⰍⰎⰏⰐⰑⰒⰓⰔⰕⰖⰗⰘⰙⰚⰛⰜⰝⰞⰟⰠⰡⰢⰣⰤⰥⰦⰧⰨⰩⰪⰫⰬⰭⰮ';
        $this->assertSame($expected, $result);

        $input = range(11312, 11358);
        $result = Text::ascii($input);
        $expected = 'ⰰⰱⰲⰳⰴⰵⰶⰷⰸⰹⰺⰻⰼⰽⰾⰿⱀⱁⱂⱃⱄⱅⱆⱇⱈⱉⱊⱋⱌⱍⱎⱏⱐⱑⱒⱓⱔⱕⱖⱗⱘⱙⱚⱛⱜⱝⱞ';
        $this->assertSame($expected, $result);

        $input = range(11392, 11490, 2);
        $result = Text::ascii($input);
        $expected = 'ⲀⲂⲄⲆⲈⲊⲌⲎⲐⲒⲔⲖⲘⲚⲜⲞⲠⲢⲤⲦⲨⲪⲬⲮⲰⲲⲴⲶⲸⲺⲼⲾⳀⳂⳄⳆⳈⳊⳌⳎⳐⳒⳔⳖⳘⳚⳜⳞⳠⳢ';
        $this->assertSame($expected, $result);

        $input = range(11393, 11491, 2);
        $result = Text::ascii($input);
        $expected = 'ⲁⲃⲅⲇⲉⲋⲍⲏⲑⲓⲕⲗⲙⲛⲝⲟⲡⲣⲥⲧⲩⲫⲭⲯⲱⲳⲵⲷⲹⲻⲽⲿⳁⳃⳅⳇⳉⳋⳍⳏⳑⳓⳕⳗⳙⳛⳝⳟⳡⳣ';
        $this->assertSame($expected, $result);

        $input = [64256, 64257, 64258, 64259, 64260, 64261, 64262, 64275, 64276, 64277, 64278, 64279];
        $result = Text::ascii($input);
        $expected = 'ﬀﬁﬂﬃﬄﬅﬆﬓﬔﬕﬖﬗ';
        $this->assertSame($expected, $result);
    }

    /**
     * Tests that generated byte values wrap to eight bits without deprecations.
     */
    public function testAsciiByteWrapping(): void
    {
        $this->assertSame("\xff\x00\x00\x80\x80", Text::ascii([-1, -256, 0x20000]));
    }

    #[DataProvider('filesizes')]
    public function testParseFileSize(array $params, int|string $expected): void
    {
        $result = Text::parseFileSize($params['size'], $params['default']);
        $this->assertSame($expected, $result);
    }

    public function testParseFileSizeException(): void
    {
        $this->expectException(InvalidArgumentException::class);
        Text::parseFileSize('bogus');
    }

    /**
     * filesizes dataprovider
     */
    public static function filesizes(): array
    {
        return [
            [['size' => '512B', 'default' => null], 512],
            [['size' => '1KB', 'default' => null], 1024],
            [['size' => '1.5KB', 'default' => null], 1536],
            [['size' => '1MB', 'default' => null], 1048576],
            [['size' => '1mb', 'default' => null], 1048576],
            [['size' => '1.5MB', 'default' => null], 1572864],
            [['size' => '1GB', 'default' => null], 1073741824],
            [['size' => '1.5GB', 'default' => null], 1610612736],
            [['size' => '1K', 'default' => null], 1024],
            [['size' => '1.5K', 'default' => null], 1536],
            [['size' => '1M', 'default' => null], 1048576],
            [['size' => '1m', 'default' => null], 1048576],
            [['size' => '1.5M', 'default' => null], 1572864],
            [['size' => '1G', 'default' => null], 1073741824],
            [['size' => '1.5G', 'default' => null], 1610612736],
            [['size' => '512', 'default' => 'Unknown type'], 512],
            [['size' => '2VB', 'default' => 'Unknown type'], 'Unknown type'],
        ];
    }

    /**
     * Test getting/setting default transliterator.
     */
    public function testGetSetTransliterator(): void
    {
        $this->assertNull(Text::getTransliterator());

        $transliterator = Transliterator::createFromRules('
            $nonletter = [:^Letter:];
            $nonletter → \'*\';
            ::Latin-ASCII;
        ');
        $this->assertInstanceOf(Transliterator::class, $transliterator);
        Text::setTransliterator($transliterator);
        $this->assertSame($transliterator, Text::getTransliterator());
    }

    /**
     * Test getting/setting default transliterator id.
     */
    public function testGetSetTransliteratorId(): void
    {
        $defaultTransliteratorId = 'Any-Latin; Latin-ASCII; [\u0080-\u7fff] remove';
        $this->assertSame($defaultTransliteratorId, Text::getTransliteratorId());

        $expected = 'Latin-ASCII;[\u0080-\u7fff] remove';
        Text::setTransliteratorId($expected);
        $this->assertSame($expected, Text::getTransliteratorId());

        $this->assertInstanceOf(Transliterator::class, Text::getTransliterator());
        $this->assertSame($expected, Text::getTransliterator()->id);

        Text::setTransliteratorId($defaultTransliteratorId);
    }

    /**
     * Data provider for testTransliterate()
     */
    public static function transliterateInputProvider(): array
    {
        return [
            [
                'Foo Bar: Not just for breakfast any-more',
                null,
                'Foo Bar: Not just for breakfast any-more',
            ],
            [
                'A æ Übérmensch på høyeste nivå! И я люблю PHP! ест. ﬁ ¦',
                null,
                'A ae Ubermensch pa hoyeste niva! I a lublu PHP! est. fi ',
            ],
            [
                'Äpfel Über Öl grün ärgert groß öko',
                transliterator_create_from_rules('
                    $AE = [Ä {A \u0308}];
                    $OE = [Ö {O \u0308}];
                    $UE = [Ü {U \u0308}];
                    [ä {a \u0308}] → ae;
                    [ö {o \u0308}] → oe;
                    [ü {u \u0308}] → ue;
                    {$AE} [:Lowercase:] → Ae;
                    {$OE} [:Lowercase:] → Oe;
                    {$UE} [:Lowercase:] → Ue;
                    $AE → AE;
                    $OE → OE;
                    $UE → UE;
                    ::Latin-ASCII;
                '),
                'Aepfel Ueber Oel gruen aergert gross oeko',
            ],
            [
                'La langue française est un attribut de souveraineté en France',
                null,
                'La langue francaise est un attribut de souverainete en France',
            ],
            [
                '!@$#exciting stuff! - what !@-# was that?',
                null,
                '!@$#exciting stuff! - what !@-# was that?',
            ],
            [
                'controller/action/りんご/1',
                null,
                'controller/action/ringo/1',
            ],
            [
                'の話が出たので大丈夫かなあと',
                null,
                'no huaga chutanode da zhang fukanaato',
            ],
            [
                'posts/view/한국어/page:1/sort:asc',
                null,
                'posts/view/hangug-eo/page:1/sort:asc',
            ],
            [
                "non\xc2\xa0breaking\xc2\xa0space",
                null,
                'non breaking space',
            ],
        ];
    }

    /**
     * testTransliterate method
     *
     * @param string $string String
     * @param \Transliterator|string|null $transliterator Transliterator
     * @param String $expected Expected string
     */
    #[DataProvider('transliterateInputProvider')]
    public function testTransliterate(string $string, ?Transliterator $transliterator, string $expected): void
    {
        $result = Text::transliterate($string, $transliterator);
        $this->assertSame($expected, $result);
    }

    public static function slugInputProvider(): array
    {
        return [
            [
                'Foo Bar: Not just for breakfast any-more',
                [],
                'Foo-Bar-Not-just-for-breakfast-any-more',
            ],
            [
                'Foo Bar: Not just for breakfast any-more',
                ['replacement' => '_'],
                'Foo_Bar_Not_just_for_breakfast_any_more',
            ],
            [
                'Foo Bar: Not just for breakfast any-more',
                ['replacement' => '+'],
                'Foo+Bar+Not+just+for+breakfast+any+more',
            ],
            [
                'A æ Übérmensch på høyeste nivå! И я люблю PHP! есть. ﬁ ¦',
                [],
                'A-ae-Ubermensch-pa-hoyeste-niva-I-a-lublu-PHP-est-fi',
            ],
            [
                'A æ Übérmensch på høyeste nivå! И я люблю PHP! есть. ﬁ ¦',
                ['transliteratorId' => 'Latin-ASCII'],
                'A-ae-Ubermensch-pa-hoyeste-niva-И-я-люблю-PHP-есть-fi',
            ],
            [
                'Äpfel Über Öl grün ärgert groß öko',
                [],
                'Apfel-Uber-Ol-grun-argert-gross-oko',
            ],
            [
                'The truth - and- more- news',
                [],
                'The-truth-and-more-news',
            ],
            [
                'The truth: and more news',
                [],
                'The-truth-and-more-news',
            ],
            [
                'La langue française est un attribut de souveraineté en France',
                [],
                'La-langue-francaise-est-un-attribut-de-souverainete-en-France',
            ],
            [
                '!@$#exciting stuff! - what !@-# was that?',
                [],
                'exciting-stuff-what-was-that',
            ],
            [
                '20% of profits went to me!',
                [],
                '20-of-profits-went-to-me',
            ],
            [
                '#this melts your face1#2#3',
                [],
                'this-melts-your-face1-2-3',
            ],
            [
                'controller/action/りんご/1',
                ['transliteratorId' => false],
                'controller-action-りんご-1',
            ],
            [
                'の話が出たので大丈夫かなあと',
                ['transliteratorId' => false],
                'の話が出たので大丈夫かなあと',
            ],
            [
                'posts/view/한국어/page:1/sort:asc',
                ['transliteratorId' => false],
                'posts-view-한국어-page-1-sort-asc',
            ],
            [
                "non\xc2\xa0breaking\xc2\xa0space",
                [],
                'non-breaking-space',
            ],
            [
                'Foo Bar: Not just for breakfast any-more',
                ['replacement' => ''],
                'FooBarNotjustforbreakfastanymore',
            ],
            [
                'clean!_me.tar.gz',
                ['preserve' => '.'],
                'clean-me.tar.gz',
            ],
            [
                'cl#ean(me',
                [],
                'cl-ean-me',
            ],
            [
                'cl#e|an(me.jpg',
                ['preserve' => '.'],
                'cl-e-an-me.jpg',
            ],
            [
                'Foo Bar: Not just for breakfast any-more',
                ['preserve' => ' '],
                'Foo Bar- Not just for breakfast any-more',
            ],
            [
                'Foo Bar: Not just for (breakfast) any-more',
                ['preserve' => ' ()'],
                'Foo Bar- Not just for (breakfast) any-more',
            ],
            [
                'Foo Bar: Not just for breakfast any-more',
                ['replacement' => null],
                'FooBarNotjustforbreakfastanymore',
            ],
            [
                'Foo Bar: Not just for breakfast any-more',
                ['replacement' => false],
                'FooBarNotjustforbreakfastanymore',
            ],
        ];
    }

    /**
     * testSlug method
     *
     * @param string $string String
     * @param array $options Options
     * @param String $expected Expected string
     */
    #[DataProvider('slugInputProvider')]
    public function testSlug(string $string, array $options, string $expected): void
    {
        $result = Text::slug($string, $options);
        $this->assertSame($expected, $result);
    }

    /**
     * Text truncateByWidth method
     */
    public function testTruncateByWidth(): void
    {
        $this->assertSame('<p>あい…', Text::truncateByWidth('<p>あいうえお</p>', 8));
        $this->assertSame('<p>あい...</p>', Text::truncateByWidth('<p>あいうえお</p>', 8, [
            'html' => true,
            'ellipsis' => '...',
        ]));
    }

    /**
     * Test _strlen method
     */
    public function testStrlen(): void
    {
        $method = new ReflectionMethod(Text::class, 'strlen');
        $strlen = function () use ($method) {
            return $method->invokeArgs(null, func_get_args());
        };

        $text = 'データベースアクセス &amp; ORM';
        $this->assertSame(20, $strlen($text, []));
        $this->assertSame(16, $strlen($text, ['html' => true]));
        $this->assertSame(30, $strlen($text, ['trimWidth' => true]));
        $this->assertSame(26, $strlen($text, ['html' => true, 'trimWidth' => true]));

        $text = '&undefined;';
        $this->assertSame(11, $strlen($text, []));
        $this->assertSame(11, $strlen($text, ['trimWidth' => true]));
        $this->assertSame(11, $strlen($text, ['html' => true]));
        $this->assertSame(11, $strlen($text, ['html' => true, 'trimWidth' => true]));
    }

    /**
     * Test _substr method
     */
    public function testSubstr(): void
    {
        $method = new ReflectionMethod(Text::class, 'substr');
        $substr = function () use ($method) {
            return $method->invokeArgs(null, func_get_args());
        };

        $text = 'データベースアクセス &amp; ORM';
        $this->assertSame('アクセス', $substr($text, 6, 4, []));
        $this->assertSame('アクセス', $substr($text, 6, 8, ['trimWidth' => true]));
        $this->assertSame('アクセス', $substr($text, 6, 4, ['html' => true]));
        $this->assertSame(' &amp; ', $substr($text, 10, 7, []));
        $this->assertSame(' &amp; ', $substr($text, 10, 7, ['trimWidth' => true]));
        $this->assertSame(' &amp; ', $substr($text, 10, 3, ['html' => true]));
        $this->assertSame(' &amp; ', $substr($text, -10, 7, []));
        $this->assertSame(' &amp; ', $substr($text, -10, 7, ['trimWidth' => true]));
        $this->assertSame(' &amp; ', $substr($text, -6, 3, ['html' => true]));
        $this->assertSame(' &amp; ', $substr($text, -10, -3, []));
        $this->assertSame(' &amp; ', $substr($text, -10, -3, ['trimWidth' => true]));
        $this->assertSame(' &amp; ', $substr($text, -6, -3, ['html' => true]));
        $this->assertSame('ORM', $substr($text, -3, 1000, []));
        $this->assertSame('ORM', $substr($text, -3, 1000, ['trimWidth' => true]));
        $this->assertSame('ORM', $substr($text, -3, 1000, ['html' => true]));
        $this->assertSame('ORM', $substr($text, -3, null, []));
        $this->assertSame('ORM', $substr($text, -3, null, ['trimWidth' => true]));
        $this->assertSame('ORM', $substr($text, -3, null, ['html' => true]));
        $this->assertSame('データ', $substr($text, -1000, 3, []));
        $this->assertSame('データ', $substr($text, -1000, 6, ['trimWidth' => true]));
        $this->assertSame('データ', $substr($text, -1000, 3, ['html' => true]));
        $this->assertSame('', $substr($text, 0, 0, []));
        $this->assertSame('', $substr($text, 0, 0, ['trimWidth' => true]));
        $this->assertSame('', $substr($text, 0, 0, ['html' => true]));
        $this->assertSame('', $substr($text, 1000, 1, []));
        $this->assertSame('', $substr($text, 1000, 1, ['trimWidth' => true]));
        $this->assertSame('', $substr($text, 1000, 1, ['html' => true]));
        $this->assertSame('', $substr($text, 0, -1000, []));
        $this->assertSame('', $substr($text, 0, -1000, ['trimWidth' => true]));
        $this->assertSame('', $substr($text, 0, -1000, ['html' => true]));

        // ABCDE
        $text = '&#65;&#66;&#67;&#68;&#69;';
        $this->assertSame('&#66;&#67;&#68;', $substr($text, 1, 3, ['html' => true]));
        $this->assertSame('&#66;&#67;&#68;', $substr($text, 1, 3, ['html' => true, 'trimWidth' => true]));
        $this->assertSame('&#66;&#67;&#68;', $substr($text, -4, -1, ['html' => true]));
        $this->assertSame('&#66;&#67;&#68;', $substr($text, -4, -1, ['html' => true, 'trimWidth' => true]));

        // あいうえお
        $text = '&#x3042;&#x3044;&#x3046;&#x3048;&#x304a;';
        $this->assertSame('&#x3044;&#x3046;&#x3048;', $substr($text, 1, 3, ['html' => true]));
        $this->assertSame('&#x3044;&#x3046;&#x3048;', $substr($text, 1, 6, ['html' => true, 'trimWidth' => true]));
        $this->assertSame('&#x3044;&#x3046;&#x3048;', $substr($text, -4, -1, ['html' => true]));
        $this->assertSame('&#x3044;&#x3046;&#x3048;', $substr($text, -4, -1, ['html' => true, 'trimWidth' => true]));
        $this->assertSame('&#x3044;&#x3046;&#x3048;', $substr($text, -4, -2, ['html' => true, 'trimWidth' => true]));
    }

    /**
     * Data provider for testMask()
     *
     * @return array<string, array>
     */
    public static function maskProvider(): array
    {
        return [
            'mask single character string' => ['a', 0, null, '*', '*'],
            'mask first N chars (credit card)' => ['4111111111111234', 0, 12, '*', '************1234'],
            'mask mid-string with length' => ['Hello World', 2, 4, '*', 'He****World'],
            'mask from offset to end' => ['sk_live_abc123', 8, null, '*', 'sk_live_******'],
            'mask entire string' => ['secret', 0, null, 'x', 'xxxxxx'],
            'offset < 0 and length = null' => ['sk_live_abc123xyz', -5, null, '*', 'sk_live_abc1*****'],
            'offset < 0 and length <= stringLength' => ['taylor@example.com', -13, 4, '*', 'taylo****ample.com'],
            'offset << 0 and length = null' => ['ilovecakephp', -99, null, '*', '************'],
            'offset << 0 and length <= stringLength' => ['ilovecakephp', -99, 3, '*', '***vecakephp'],
            'offset = stringLength' => ['hello', 5, null, '*', 'hello'],
            'offset > stringLength' => ['hello', 999, null, '*', 'hello'],
            'length > stringLength' => ['hello', 3, 100, '*', 'hel**'],
            'length = 0' => ['hello', 2, 0, '*', 'hello'],
            'empty string' => ['', 0, null, '*', ''],
            'multibyte string masked mid' => ['こんにちは', 1, 3, '*', 'こ***は'],
            'multibyte string masked full' => ['こんにちは', 0, null, 'x', 'xxxxx'],
            'multibyte negative offset' => ['こんにちは', -2, null, '*', 'こんに**'],
            'multibyte mask character' => ['hello', 1, 3, 'ক', 'hকককo'],
        ];
    }

    /**
     * testMask method
     *
     * @param string $string Input String
     * @param int $offset Start position
     * @param int|null $length Length of the masked portion
     * @param string $maskCharacter Mask character
     * @param string $expected Expected string
     */
    #[DataProvider('maskProvider')]
    public function testMask(string $string, int $offset, ?int $length, string $maskCharacter, string $expected): void
    {
        $result = Text::mask($string, $offset, $length, $maskCharacter);
        $this->assertSame($expected, $result);
    }

    /**
     * Data provider for testMaskThrowsOnInvalidMaskCharacter()
     *
     * @return array<string, array>
     */
    public static function maskInvalidCharacterProvider(): array
    {
        return [
            'empty mask' => ['ilovecakephp', 0, 3, ''],
            'multi-char mask' => ['ilovecakephp', 0, 3, '**'],
        ];
    }

    /**
     * testMaskThrowsOnInvalidMaskCharacter method
     *
     * @param string $string Input String
     * @param int $offset Start position
     * @param int|null $length Length of the masked portion
     * @param string $maskCharacter Mask character
     */
    #[DataProvider('maskInvalidCharacterProvider')]
    public function testMaskThrowsOnInvalidMaskCharacter(
        string $string,
        int $offset,
        ?int $length,
        string $maskCharacter,
    ): void {
        $this->expectException(InvalidArgumentException::class);
        Text::mask($string, $offset, $length, $maskCharacter);
    }

    /**
     * Data provider for testmaskValue()
     *
     * @return array<string, array>
     */
    public static function maskValueProvider(): array
    {
        return [
            'single needle single match' => ['hello world', ['world'], '*', 'hello *****'],
            'single needle multiple matches' => ['hello world hello', ['hello'], '*', '***** world *****'],
            'multiple needles' => ['hello world', ['world', 'hell'], '*', '****o *****'],
            'overlapping needles (prefer first match example - 1)' => [
                'hello world',
                ['hel', 'hello'],
                '*',
                '***lo world',
            ],
            'overlapping needles (prefer first match example - 2)' => [
                'hello world',
                ['hello', 'hel'],
                '*',
                '***** world',
            ],
            'no matches' => ['hello world', ['foo'], '*', 'hello world'],
            'empty needles' => ['hello world', [''], '*', 'hello world'],
            'no needles' => ['hello world', [], '*', 'hello world'],
            'empty string' => ['', ['hello'], '*', ''],
            'regex special characters in needle' => ['a.c a*c a+c', ['a.c', 'a*c'], '#', '### ### a+c'],
            'multibyte string' => ['私は ケーキphp が大好きです', ['ケーキ'], '!', '私は !!!php が大好きです'],
            'multibyte mask character' => ['私は ケーキphp が大好きです', ['ケーキ'], 'ক', '私は কককphp が大好きです'],
        ];
    }

    /**
     * testMaskValue method
     *
     * @param string $string Input string
     * @param array $needles Needles to mask
     * @param string $maskCharacter Mask character
     * @param string $expected Expected output
     */
    #[DataProvider('maskValueProvider')]
    public function testMaskValue(string $string, array $needles, string $maskCharacter, string $expected): void
    {
        $result = Text::maskValue($string, $needles, $maskCharacter);
        $this->assertSame($expected, $result);
    }

    /**
     * Data provider for invalid mask characters
     *
     * @return array<string, array>
     */
    public static function maskValueInvalidCharacterProvider(): array
    {
        return [
            'empty mask character' => ['hello', ['he'], ''],
            'multi-character mask' => ['hello', ['he'], '**'],
        ];
    }

    /**
     * testMaskValueThrowsOnInvalidMaskCharacter method
     */
    #[DataProvider('maskValueInvalidCharacterProvider')]
    public function testMaskValueThrowsOnInvalidMaskCharacter(
        string $string,
        array $needles,
        string $maskCharacter,
    ): void {
        $this->expectException(InvalidArgumentException::class);
        Text::maskValue($string, $needles, $maskCharacter);
    }

    /**
     * Data provider for testMaskRegex()
     *
     * @return array<string, array>
     */
    public static function maskRegexProvider(): array
    {
        return [
            'empty string' => ['', '/\d+/', '*', ''],
            'empty pattern array' => ['hello', [], '*', 'hello'],
            'empty pattern string' => ['hello', '', '*', 'hello'],
            'no match' => ['hello world', '/\d+/', '*', 'hello world'],
            'single match' => ['my pin is 1234', '/\d+/', '*', 'my pin is ****'],
            'multiple matches' => ['a1 b22 c333', '/\d+/', '*', 'a* b** c***'],
            'string pattern' => ['foo bar', '/\b\w+\b/', '*', '*** ***'],
            'array of patterns applied sequentially' => [
                'hello 123 world',
                ['/\d+/', '/[a-z]+/'],
                '*',
                '***** *** *****',
            ],
            'custom mask character' => ['token: abc123', '/[a-z0-9]+/', 'x', 'xxxxx: xxxxxx'],
            'multibyte string' => ['私は123です', '/\d+/', 'x', '私はxxxです'],
            'multibyte mask character' => ['secret123', '/\d+/', 'ক', 'secretককক'],
        ];
    }

    /**
     * testMaskRegex method
     *
     * @param string $string Input string
     * @param array|string $patterns Regex patterns
     * @param string $maskCharacter Mask character
     * @param string $expected Expected output
     */
    #[DataProvider('maskRegexProvider')]
    public function testMaskRegex(string $string, array|string $patterns, string $maskCharacter, string $expected): void
    {
        $result = Text::maskRegex($string, $patterns, $maskCharacter);
        $this->assertSame($expected, $result);
    }

    /**
     * Data provider for testMaskRegexThrowsOnInvalidMaskCharacter()
     *
     * @return array<string, array>
     */
    public static function maskRegexInvalidCharacterProvider(): array
    {
        return [
            'empty mask character' => ['hello', '/\w+/', ''],
            'multi-character mask' => ['hello', '/\w+/', '**'],
        ];
    }

    /**
     * testMaskRegexThrowsOnInvalidMaskCharacter method
     */
    #[DataProvider('maskRegexInvalidCharacterProvider')]
    public function testMaskRegexThrowsOnInvalidMaskCharacter(
        string $string,
        string $patterns,
        string $maskCharacter,
    ): void {
        $this->expectException(InvalidArgumentException::class);
        Text::maskRegex($string, $patterns, $maskCharacter);
    }

    /**
     * Data provider for testMaskPartialRegex()
     *
     * @return array<string, array>
     */
    public static function maskPartialRegexProvider(): array
    {
        return [
            'empty string' => ['', '/\d+/', 0, 0, '*', ''],
            'empty pattern array' => ['secret', [], 0, 0, '*', 'secret'],
            'empty pattern string' => ['secret', '', 0, 0, '*', 'secret'],
            'no showLeading or showTrailing masks fully' => ['pin: 1234', '/\d+/', 0, 0, '*', 'pin: ****'],
            'showLeading only' => ['card: 4242424242424242', '/\d{16}/', 2, 0, '*', 'card: 42**************'],
            'showTrailing only' => ['card: 4242424242424242', '/\d{16}/', 0, 4, '*', 'card: ************4242'],
            'showLeading and showTrailing' => ['Secret Codeword', '/\b\w+\b/', 1, 1, '*', 'S****t C******d'],
            'showLeading + showTrailing equals match length' => ['ab', '/\w+/', 1, 1, '*', 'ab'],
            'showLeading + showTrailing exceeds match length' => ['a', '/\w+/', 1, 1, '*', 'a'],
            'multiple matches each partially masked' => ['hello world', '/\b\w+\b/', 2, 1, '*', 'he**o wo**d'],
            'string pattern' => ['hello', '/\b\w+\b/', 1, 0, '*', 'h****'],
            'array of patterns applied sequentially' => ['abc 123', ['/[a-z]+/', '/\d+/'], 1, 1, '*', 'a*c 1*3'],
            'custom mask character' => ['secret', '/\w+/', 2, 1, '-', 'se---t'],
            'multibyte string' => ['こんにちは', '/.+/u', 1, 1, '*', 'こ***は'],
        ];
    }

    /**
     * testMaskPartialRegex method
     *
     * @param string $string Input string
     * @param array|string $patterns Regex patterns
     * @param int $showLeading Number of leading chars to leave unmasked
     * @param int $showTrailing Number of trailing chars to leave unmasked
     * @param string $maskCharacter Mask character
     * @param string $expected Expected output
     */
    #[DataProvider('maskPartialRegexProvider')]
    public function testMaskPartialRegex(
        string $string,
        array|string $patterns,
        int $showLeading,
        int $showTrailing,
        string $maskCharacter,
        string $expected,
    ): void {
        $result = Text::maskPartialRegex($string, $patterns, $showLeading, $showTrailing, $maskCharacter);
        $this->assertSame($expected, $result);
    }

    /**
     * Data provider for testMaskPartialRegexThrowsOnInvalidInput()
     *
     * @return array<string, array>
     */
    public static function maskPartialRegexInvalidInputProvider(): array
    {
        return [
            'empty mask character' => ['hello', '/\w+/', 0, 0, ''],
            'multi-character mask' => ['hello', '/\w+/', 0, 0, '**'],
            'negative showLeading' => ['hello', '/\w+/', -1, 0, '*'],
            'negative showTrailing' => ['hello', '/\w+/', 0, -1, '*'],
        ];
    }

    /**
     * testMaskPartialRegexThrowsOnInvalidInput method
     */
    #[DataProvider('maskPartialRegexInvalidInputProvider')]
    public function testMaskPartialRegexThrowsOnInvalidInput(
        string $string,
        string $patterns,
        int $showLeading,
        int $showTrailing,
        string $maskCharacter,
    ): void {
        $this->expectException(InvalidArgumentException::class);
        Text::maskPartialRegex($string, $patterns, $showLeading, $showTrailing, $maskCharacter);
    }
}
