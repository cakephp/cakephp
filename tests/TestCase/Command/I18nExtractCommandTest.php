<?php
declare(strict_types=1);

/**
 * CakePHP :  Rapid Development Framework (https://cakephp.org)
 * Copyright (c) Cake Software Foundation, Inc. (https://cakefoundation.org)
 *
 * Licensed under The MIT License
 * For full copyright and license information, please see the LICENSE.txt
 * Redistributions of files must retain the above copyright notice.
 *
 * @copyright     Copyright (c) Cake Software Foundation, Inc. (https://cakefoundation.org)
 * @link          https://cakephp.org CakePHP Project
 * @since         1.2.0
 * @license       https://opensource.org/licenses/mit-license.php MIT License
 */
namespace Cake\Test\TestCase\Command;

use Cake\Command\I18n\Extractor\ExtractorInterface;
use Cake\Command\I18n\MessageCatalog;
use Cake\Command\I18n\Writer\PotWriter;
use Cake\Command\I18n\Writer\WriterInterface;
use Cake\Command\I18nExtractCommand;
use Cake\Console\Arguments;
use Cake\Console\ConsoleIo;
use Cake\Console\TestSuite\ConsoleIntegrationTestTrait;
use Cake\Console\TestSuite\StubConsoleInput;
use Cake\Console\TestSuite\StubConsoleOutput;
use Cake\Core\Configure;
use Cake\Core\Exception\CakeException;
use Cake\TestSuite\TestCase;
use Cake\Utility\Filesystem;
use stdClass;
use TestApp\I18n\CollectingWriter;
use TestApp\I18n\LineExtractor;

/**
 * I18nExtractCommandTest
 */
class I18nExtractCommandTest extends TestCase
{
    use ConsoleIntegrationTestTrait;

    /**
     * @var string
     */
    protected $path;

    /**
     * setUp method
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->setAppNamespace();

        $this->path = TMP . 'tests/extract_task_test';
        $fs = new Filesystem();
        $fs->deleteDir($this->path);
        $fs->mkdir($this->path . DS . 'locale');
    }

    /**
     * tearDown method
     */
    protected function tearDown(): void
    {
        parent::tearDown();

        $fs = new Filesystem();
        $fs->deleteDir($this->path);
        $this->clearPlugins();
    }

    /**
     * testExecute method
     */
    public function testExecute(): void
    {
        $this->exec(
            'i18n extract ' .
            '--merge=no ' .
            '--extract-core=no ' .
            '--paths=' . TEST_APP . 'templates' . DS . 'Pages ' .
            '--output=' . $this->path . DS,
        );
        $this->assertExitSuccess();
        $this->assertFileExists($this->path . DS . 'default.pot');
        $result = file_get_contents($this->path . DS . 'default.pot');

        $this->assertFileDoesNotExist($this->path . DS . 'cake.pot');

        // The additional "./tests/test_app" is just due to the wonky folder structure of the test app.
        // In a regular app the path would start with "./templates".
        $pattern = '@\#: \./tests/test_app/templates/Pages/extract\.php:\d+\n';
        $pattern .= '\#: \./tests/test_app/templates/Pages/extract\.php:\d+\n';
        $pattern .= 'msgid "You have %d new message."\nmsgid_plural "You have %d new messages."@';
        $this->assertMatchesRegularExpression($pattern, $result);

        $pattern = '/msgid "You have %d new message."\nmsgstr ""/';
        $this->assertDoesNotMatchRegularExpression($pattern, $result, 'No duplicate msgid');

        $pattern = '@\#: \./tests/test_app/templates/Pages/extract\.php:\d+\n';
        $pattern .= 'msgid "You deleted %d message."\nmsgid_plural "You deleted %d messages."@';
        $this->assertMatchesRegularExpression($pattern, $result);

        $pattern = '@\#: \./tests/test_app/templates/Pages/extract\.php:\d+\nmsgid "';
        $pattern .= 'Hot features!';
        $pattern .= '\\\n - No Configuration: Set-up the database and let the magic begin';
        $pattern .= '\\\n - Extremely Simple: Just look at the name...It\'s Cake';
        $pattern .= '\\\n - Active, Friendly Community: Join us #cakephp on IRC. We\'d love to help you get started';
        $pattern .= '"\nmsgstr ""@';
        $this->assertMatchesRegularExpression($pattern, $result);

        $this->assertStringContainsString('msgid "double \\"quoted\\""', $result, 'Strings with quotes not handled correctly');
        $this->assertStringContainsString("msgid \"single 'quoted'\"", $result, 'Strings with quotes not handled correctly');

        $pattern = '@\#: \./tests/test_app/templates/Pages/extract\.php:\d+\n';
        $pattern .= 'msgctxt "mail"\n';
        $pattern .= 'msgid "letter"@';
        $this->assertMatchesRegularExpression($pattern, $result);

        $pattern = '@\#: \./tests/test_app/templates/Pages/extract\.php:\d+\n';
        $pattern .= 'msgctxt "alphabet"\n';
        $pattern .= 'msgid "letter"@';
        $this->assertMatchesRegularExpression($pattern, $result);

        // extract.php - reading the domain.pot
        $result = file_get_contents($this->path . DS . 'domain.pot');

        $pattern = '/msgid "You have %d new message."\nmsgid_plural "You have %d new messages."/';
        $this->assertDoesNotMatchRegularExpression($pattern, $result);
        $pattern = '/msgid "You deleted %d message."\nmsgid_plural "You deleted %d messages."/';
        $this->assertDoesNotMatchRegularExpression($pattern, $result);

        $pattern = '/msgid "You have %d new message \(domain\)."\nmsgid_plural "You have %d new messages \(domain\)."/';
        $this->assertMatchesRegularExpression($pattern, $result);
        $pattern = '/msgid "You deleted %d message \(domain\)."\nmsgid_plural "You deleted %d messages \(domain\)."/';
        $this->assertMatchesRegularExpression($pattern, $result);
    }

    /**
     * testExecute with no paths
     */
    public function testExecuteNoPathOption(): void
    {
        $this->exec(
            'i18n extract ' .
            '--merge=no ' .
            '--extract-core=no ' .
            '--output=' . $this->path . DS,
            [
                TEST_APP . 'templates' . DS,
                'D',
            ],
        );
        $this->assertExitSuccess();
        $this->assertFileExists($this->path . DS . 'default.pot');
    }

    /**
     * testExecute with merging on method
     */
    public function testExecuteMerge(): void
    {
        $this->exec(
            'i18n extract ' .
            '--merge=yes ' .
            '--extract-core=no ' .
            '--paths=' . TEST_APP . 'templates' . DS . 'Pages ' .
            '--output=' . $this->path . DS,
        );
        $this->assertExitSuccess();
        $this->assertFileExists($this->path . DS . 'default.pot');
        $this->assertFileDoesNotExist($this->path . DS . 'cake.pot');
        $this->assertFileDoesNotExist($this->path . DS . 'domain.pot');
    }

    /**
     * test exclusions
     */
    public function testExtractWithExclude(): void
    {
        $this->exec(
            'i18n extract ' .
            '--extract-core=no ' .
            '--exclude=Pages,Layout ' .
            '--paths=' . TEST_APP . 'templates' . DS . ' ' .
            '--output=' . $this->path . DS,
        );
        $this->assertExitSuccess();
        $this->assertFileExists($this->path . DS . 'default.pot');
        $result = file_get_contents($this->path . DS . 'default.pot');

        $pattern = '/\#: .*extract\.php:\d+\n/';
        $this->assertDoesNotMatchRegularExpression($pattern, $result);

        $pattern = '/\#: .*default\.php:\d+\n/';
        $this->assertDoesNotMatchRegularExpression($pattern, $result);
    }

    /**
     * testExtractWithoutLocations method
     */
    public function testExtractWithoutLocations(): void
    {
        $this->exec(
            'i18n extract ' .
            '--extract-core=no ' .
            '--no-location=true ' .
            '--exclude=Pages,Layout ' .
            '--paths=' . TEST_APP . 'templates' . DS . ' ' .
            '--output=' . $this->path . DS,
        );
        $this->assertExitSuccess();
        $this->assertFileExists($this->path . DS . 'default.pot');

        $result = file_get_contents($this->path . DS . 'default.pot');

        $pattern = '/\n\#: .*\n/';
        $this->assertDoesNotMatchRegularExpression($pattern, $result);
    }

    /**
     * test extract can read more than one path.
     */
    public function testExtractMultiplePaths(): void
    {
        $this->exec(
            'i18n extract ' .
            '--extract-core=no ' .
            '--exclude=Pages,Layout ' .
            '--paths=' . TEST_APP . 'templates/Pages,' .
                TEST_APP . 'templates/Posts ' .
            '--output=' . $this->path . DS,
        );
        $this->assertExitSuccess();
        $result = file_get_contents($this->path . DS . 'default.pot');

        $pattern = '/msgid "Add User"/';
        $this->assertMatchesRegularExpression($pattern, $result);
    }

    /**
     * Tests that it is possible to exclude plugin paths by enabling the param option for the ExtractTask
     */
    public function testExtractExcludePlugins(): void
    {
        static::setAppNamespace();
        $this->exec(
            'i18n extract ' .
            '--extract-core=no ' .
            '--exclude-plugins=true ' .
            '--paths=' . TEST_APP . 'TestApp/ ' .
            '--output=' . $this->path . DS,
        );
        $this->assertExitSuccess();

        $result = file_get_contents($this->path . DS . 'default.pot');
        $this->assertDoesNotMatchRegularExpression('#TestPlugin#', $result);
    }

    /**
     * Test that is possible to extract messages from a single plugin
     */
    public function testExtractPlugin(): void
    {
        Configure::write('Plugins.autoload', ['TestPlugin']);

        $this->exec(
            'i18n extract ' .
            '--extract-core=no ' .
            '--plugin=TestPlugin ' .
            '--output=' . $this->path . DS,
        );
        $this->assertExitSuccess();

        $result = file_get_contents($this->path . DS . 'default.pot');
        $this->assertDoesNotMatchRegularExpression('#Pages#', $result);
        $this->assertMatchesRegularExpression('/translate\.php:\d+/', $result);
        $this->assertStringContainsString('This is a translatable string', $result);

        Configure::delete('Plugins.autoload');
    }

    /**
     * Test that is possible to extract messages from a vendor prefixed plugin.
     */
    public function testExtractVendorPrefixedPlugin(): void
    {
        $this->loadPlugins(['Company/TestPluginThree']);

        $this->exec(
            'i18n extract ' .
            '--extract-core=no ' .
            '--plugin=Company/TestPluginThree ' .
            '--output=' . $this->path . DS,
        );
        $this->assertExitSuccess();

        $result = file_get_contents($this->path . DS . 'company_test_plugin_three.pot');
        $this->assertDoesNotMatchRegularExpression('#Pages#', $result);
        $this->assertMatchesRegularExpression('/default\.php:\d+/', $result);
        $this->assertStringContainsString('A vendor message', $result);
    }

    /**
     * Test that the extract shell overwrites existing files with the overwrite parameter
     */
    public function testExtractOverwrite(): void
    {
        file_put_contents($this->path . DS . 'default.pot', 'will be overwritten');
        $this->assertFileExists($this->path . DS . 'default.pot');
        $original = file_get_contents($this->path . DS . 'default.pot');

        $this->exec(
            'i18n extract ' .
            '--extract-core=no ' .
            '--overwrite ' .
            '--paths=' . TEST_APP . 'TestApp/ ' .
            '--output=' . $this->path . DS,
        );
        $this->assertExitSuccess();

        $result = file_get_contents($this->path . DS . 'default.pot');
        $this->assertNotEquals($original, $result);
    }

    /**
     *  Test that the extract shell scans the core libs
     */
    public function testExtractCore(): void
    {
        $this->exec(
            'i18n extract ' .
            '--extract-core=yes ' .
            '--paths=' . TEST_APP . 'TestApp/ ' .
            '--output=' . $this->path . DS,
        );
        $this->assertInstanceOf(StubConsoleOutput::class, $this->_err);
        $this->assertEmpty($this->_err->messages(), 'Should not have output to stderr');
        $this->assertExitSuccess();

        $this->assertFileExists($this->path . DS . 'cake.pot');
        $result = file_get_contents($this->path . DS . 'cake.pot');
        $this->assertIsString($result);

        $pattern = '/#: Console\/Templates\//';
        $this->assertDoesNotMatchRegularExpression($pattern, $result);

        $pattern = '/#: Test\//';
        $this->assertDoesNotMatchRegularExpression($pattern, $result);
    }

    /**
     * Test when marker-error option is set
     * When marker-error is unset, it's already test
     * with other functions like testExecute that not detects error because err never called
     */
    public function testMarkerErrorSets(): void
    {
        $this->exec(
            'i18n extract ' .
            '--marker-error ' .
            '--merge=no ' .
            '--extract-core=no ' .
            '--paths=' . TEST_APP . 'templates/Pages ' .
            '--output=' . $this->path . DS,
        );
        $this->assertExitSuccess();
        $this->assertErrorContains('Invalid marker content in');
        $this->assertErrorContains('extract.php');
    }

    /**
     * Test extraction of Label attribute strings from enum cases.
     */
    public function testExtractLabelAttributes(): void
    {
        $this->exec(
            'i18n extract ' .
            '--merge=no ' .
            '--extract-core=no ' .
            '--paths=' . TEST_APP . 'TestApp/Model/Enum ' .
            '--output=' . $this->path . DS,
        );
        $this->assertExitSuccess();
        $this->assertFileExists($this->path . DS . 'default.pot');
        $result = file_get_contents($this->path . DS . 'default.pot');

        $this->assertStringContainsString('msgid "Published"', $result);
        $this->assertStringContainsString('msgid "Unpublished"', $result);

        $pattern = '/msgctxt "article_status"\nmsgid "Archived"/';
        $this->assertMatchesRegularExpression($pattern, $result);
    }

    /**
     * test relative-paths option
     */
    public function testExtractWithRelativePaths(): void
    {
        $this->exec(
            'i18n extract ' .
            '--extract-core=no ' .
            '--paths=' . TEST_APP . 'templates ' .
            '--output=' . $this->path . DS,
        );
        $this->assertExitSuccess();
        $this->assertFileExists($this->path . DS . 'default.pot');
        $result = file_get_contents($this->path . DS . 'default.pot');

        $expected = '#: ./tests/test_app/templates/Pages/extract.php:';
        $this->assertStringContainsString($expected, $result);
    }

    /**
     * test invalid path options
     */
    public function testExtractWithInvalidPaths(): void
    {
        $this->exec(
            'i18n extract ' .
            '--extract-core=no ' .
            '--paths=' . TEST_APP . 'templates,' . TEST_APP . 'unknown ' .
            '--output=' . $this->path . DS,
        );
        $this->assertExitSuccess();
        $this->assertFileExists($this->path . DS . 'default.pot');
        $result = file_get_contents($this->path . DS . 'default.pot');

        $expected = '#: ./tests/test_app/templates/Pages/extract.php:';
        $this->assertStringContainsString($expected, $result);
    }

    /**
     * Test with associative arrays in App.path.locales and App.path.templates.
     */
    public function testExtractWithAssociativePaths(): void
    {
        Configure::write('App.paths', [
            'plugins' => ['customKey' => TEST_APP . 'Plugin' . DS],
            'templates' => ['customKey' => TEST_APP . 'templates' . DS],
            'locales' => ['customKey' => TEST_APP . 'resources' . DS . 'locales' . DS],
        ]);

        $this->exec(
            'i18n extract ' .
            '--merge=no ' .
            '--extract-core=no ',
            [
                // Sending two empty inputs so \Cake\Command\I18nExtractCommand::_getPaths()
                // loops through all paths
                '',
                '',
                'D',
                $this->path . DS,
            ],
        );
        $this->assertExitSuccess();
        $this->assertFileExists($this->path . DS . 'default.pot');
        $result = file_get_contents($this->path . DS . 'default.pot');

        $expected = '#: ./tests/test_app/templates/Pages/extract.php:';
        $this->assertStringContainsString($expected, $result);
    }

    /**
     * Test extracting messages from additional file types using configured extractors.
     */
    public function testExtractWithConfiguredExtractor(): void
    {
        Configure::write('I18n.extract.extractors', [
            ...I18nExtractCommand::DEFAULT_EXTRACTORS,
            LineExtractor::class,
        ]);

        $this->exec(
            'i18n extract ' .
            '--merge=no ' .
            '--extract-core=no ' .
            '--paths=' . TEST_APP . 'templates' . DS . 'I18nExtract,' . TEST_APP . 'templates' . DS . 'Pages ' .
            '--output=' . $this->path . DS,
        );
        $this->assertExitSuccess();

        $result = file_get_contents($this->path . DS . 'default.pot');
        $file = './tests/test_app/templates/I18nExtract/messages.i18n.txt';

        $this->assertStringContainsString("#: {$file}:1\nmsgid \"Hello from a custom template\"\nmsgstr \"\"", $result);
        $this->assertStringContainsString("#: {$file}:2\nmsgid \"Say \\\"hi\\\"\"\nmsgstr \"\"", $result);
        $this->assertStringContainsString("#: {$file}:4\nmsgctxt \"menu\"\nmsgid \"Open\"\nmsgstr \"\"", $result);
        $this->assertStringNotContainsString('Missing plural', $result);

        // PHP files are still parsed by the default extractors
        $this->assertStringContainsString('#: ./tests/test_app/templates/Pages/extract.php:', $result);

        $result = file_get_contents($this->path . DS . 'my_domain.pot');
        $expected = "#: {$file}:3\nmsgid \"One item\"\nmsgid_plural \"%d items\"\nmsgstr[0] \"\"\nmsgstr[1] \"\"";
        $this->assertStringContainsString($expected, $result);
    }

    /**
     * Test configured extractors replace the default extractors.
     */
    public function testConfiguredExtractorsReplaceDefaults(): void
    {
        Configure::write('I18n.extract.extractors', [new LineExtractor()]);

        $this->exec(
            'i18n extract ' .
            '--merge=no ' .
            '--extract-core=no ' .
            '--paths=' . TEST_APP . 'templates' . DS . 'I18nExtract,' . TEST_APP . 'templates' . DS . 'Pages ' .
            '--output=' . $this->path . DS,
        );
        $this->assertExitSuccess();

        $result = file_get_contents($this->path . DS . 'default.pot');
        $this->assertStringContainsString('msgid "Hello from a custom template"', $result);
        $this->assertStringNotContainsString('extract.php', $result);
    }

    /**
     * Test all extractors matching a file are run for it.
     */
    public function testMultipleExtractorsForSameFile(): void
    {
        $extractor = new class implements ExtractorInterface {
            public function getFilePatterns(): array
            {
                return ['*.php'];
            }

            public function extract(string $file, string $code, MessageCatalog $catalog): void
            {
                $catalog->add('default', 'Added by a second extractor', file: $file, line: 1);
            }
        };
        Configure::write('I18n.extract.extractors', [...I18nExtractCommand::DEFAULT_EXTRACTORS, $extractor]);

        $this->exec(
            'i18n extract ' .
            '--merge=no ' .
            '--extract-core=no ' .
            '--files=' . TEST_APP . 'templates' . DS . 'Pages' . DS . 'extract.php ' .
            '--paths=' . TEST_APP . 'templates' . DS . 'Pages ' .
            '--output=' . $this->path . DS,
        );
        $this->assertExitSuccess();

        $result = file_get_contents($this->path . DS . 'default.pot');
        $this->assertStringContainsString('msgid "Editing this Page"', $result);
        $expected = "#: ./tests/test_app/templates/Pages/extract.php:1\nmsgid \"Added by a second extractor\"";
        $this->assertStringContainsString($expected, $result);
    }

    /**
     * Test marker errors reported by extractors are displayed.
     */
    public function testExtractorMarkerError(): void
    {
        Configure::write('I18n.extract.extractors', [LineExtractor::class]);

        $this->exec(
            'i18n extract ' .
            '--marker-error ' .
            '--merge=no ' .
            '--extract-core=no ' .
            '--paths=' . TEST_APP . 'templates' . DS . 'I18nExtract ' .
            '--output=' . $this->path . DS,
        );
        $this->assertExitSuccess();
        $file = TEST_APP . 'templates' . DS . 'I18nExtract' . DS . 'messages.i18n.txt';
        $this->assertErrorContains('Invalid marker content in ' . $file . ':5');
        $this->assertErrorContains('* __n(Missing plural)');
    }

    /**
     * Test files of other types are ignored without a matching extractor.
     */
    public function testExtractWithoutExtractorIgnoresOtherFiles(): void
    {
        $this->exec(
            'i18n extract ' .
            '--merge=no ' .
            '--extract-core=no ' .
            '--paths=' . TEST_APP . 'templates' . DS . 'I18nExtract ' .
            '--output=' . $this->path . DS,
        );
        $this->assertExitSuccess();
        $this->assertFileDoesNotExist($this->path . DS . 'default.pot');
    }

    /**
     * Test using a configured writer.
     */
    public function testConfiguredWriter(): void
    {
        $writer = new CollectingWriter();
        Configure::write('I18n.extract.writer', $writer);

        $this->exec(
            'i18n extract ' .
            '--merge=yes ' .
            '--no-location ' .
            '--extract-core=no ' .
            '--paths=' . TEST_APP . 'templates' . DS . 'Pages ' .
            '--output=' . $this->path . DS,
        );
        $this->assertExitSuccess();
        $this->assertOutputContains('Collected ');
        $this->assertFileDoesNotExist($this->path . DS . 'default.pot');

        $this->assertNotNull($writer->catalog);
        $this->assertSame(['default', 'domain'], $writer->catalog->getDomains());
        $this->assertSame([
            'output' => $this->path . DS,
            'merge' => true,
            'overwrite' => false,
            'location' => false,
        ], $writer->options);
    }

    /**
     * Test using a configured writer that does not need console IO.
     */
    public function testConfiguredWriterWithoutConsoleIo(): void
    {
        $writer = new class implements WriterInterface {
            public ?MessageCatalog $catalog = null;

            public array $options = [];

            public function write(MessageCatalog $catalog, array $options): void
            {
                $this->catalog = $catalog;
                $this->options = $options;
            }
        };
        Configure::write('I18n.extract.writer', $writer);

        $this->exec(
            'i18n extract ' .
            '--extract-core=no ' .
            '--paths=' . TEST_APP . 'templates' . DS . 'Pages ' .
            '--output=' . $this->path . DS,
        );
        $this->assertExitSuccess();
        $this->assertFileDoesNotExist($this->path . DS . 'default.pot');
        $this->assertNotNull($writer->catalog);
        $this->assertSame(['default', 'domain'], $writer->catalog->getDomains());
    }

    /**
     * Test defaults and setters for extractors and writer.
     */
    public function testExtractorsAndWriterAccessors(): void
    {
        $command = new I18nExtractCommand();
        $this->assertSame(
            I18nExtractCommand::DEFAULT_EXTRACTORS,
            array_map(get_class(...), $command->getExtractors()),
        );
        $this->assertInstanceOf(PotWriter::class, $command->getWriter());

        $extractor = new LineExtractor();
        $writer = new CollectingWriter();
        $command->setExtractors([$extractor])->setWriter($writer);
        $this->assertSame([$extractor], $command->getExtractors());
        $this->assertSame($writer, $command->getWriter());
    }

    /**
     * Test invalid configured extractors throw an exception.
     */
    public function testInvalidConfiguredExtractor(): void
    {
        Configure::write('I18n.extract.extractors', [stdClass::class]);

        $this->expectException(CakeException::class);
        $this->expectExceptionMessage('Extractors configured in `I18n.extract.extractors` must implement');

        (new I18nExtractCommand())->getExtractors();
    }

    /**
     * Test an invalid configured writer throws an exception.
     */
    public function testInvalidConfiguredWriter(): void
    {
        Configure::write('I18n.extract.writer', stdClass::class);

        $this->expectException(CakeException::class);
        $this->expectExceptionMessage('The writer configured in `I18n.extract.writer` must implement');

        (new I18nExtractCommand())->getWriter();
    }

    /**
     * Run a command instance with the given extra arguments.
     *
     * @param \Cake\Command\I18nExtractCommand $command The command.
     * @param list<string> $argv Additional arguments.
     */
    protected function runCommand(I18nExtractCommand $command, array $argv = []): StubConsoleOutput
    {
        $out = new StubConsoleOutput();
        $io = new ConsoleIo($out, new StubConsoleOutput(), new StubConsoleInput([]));
        $command->run([
            '--merge=no',
            '--extract-core=no',
            '--paths=' . TEST_APP . 'templates' . DS . 'Pages',
            '--output=' . $this->path . DS,
            ...$argv,
        ], $io);

        return $out;
    }

    /**
     * Test subclasses overriding `_extract()` still get the extracted messages in `$_translations`.
     */
    public function testLegacyExtractOverrideReadsTranslations(): void
    {
        Configure::write('I18n.extract.extractors', [...I18nExtractCommand::DEFAULT_EXTRACTORS, LineExtractor::class]);

        $command = new class extends I18nExtractCommand {
            public array $collected = [];

            protected function _extract(Arguments $args, ConsoleIo $io): void
            {
                $this->_extractTokens($args, $io);
                $this->collected = $this->_translations;
            }
        };
        $this->runCommand($command, [
            '--paths=' . TEST_APP . 'templates' . DS . 'Pages,' . TEST_APP . 'templates' . DS . 'I18nExtract',
        ]);

        $this->assertFileDoesNotExist($this->path . DS . 'default.pot');
        $translations = $command->collected;
        $file = '.' . DS . 'tests' . DS . 'test_app' . DS . 'templates' . DS . 'I18nExtract' . DS . 'messages.i18n.txt';
        $this->assertSame(
            ['msgid_plural' => false, 'references' => [$file => [2]]],
            $translations['default']['Say \"hi\"'][''],
        );
        $this->assertSame('%d items', $translations['my_domain']['One item']['']['msgid_plural']);
        $this->assertArrayHasKey('mail', $translations['default']['letter']);
        $this->assertArrayHasKey('double \"quoted\"', $translations['default']);
        $this->assertSame(
            'You have %d new messages.',
            $translations['default']['You have %d new message.']['']['msgid_plural'],
        );
    }

    /**
     * Test subclasses overriding the deprecated PHP parsing methods keep working.
     */
    public function testLegacyParseOverride(): void
    {
        $command = new class extends I18nExtractCommand {
            public array $parsed = [];

            protected function _parse(ConsoleIo $io, string $functionName, array $map): void
            {
                $this->parsed[] = $functionName;
                parent::_parse($io, $functionName, $map);
            }
        };
        $this->runCommand($command);

        $this->assertSame(array_keys(MessageCatalog::TRANSLATION_FUNCTIONS), array_unique($command->parsed));
        $result = file_get_contents($this->path . DS . 'default.pot');
        $this->assertStringContainsString('msgid "double \"quoted\""', $result);
    }

    /**
     * Test subclasses overriding the deprecated `.pot` writing methods keep working.
     */
    public function testLegacyWriterOverride(): void
    {
        $command = new class extends I18nExtractCommand {
            protected function _writeHeader(string $domain): string
            {
                return "# Custom header for {$domain}\n" . parent::_writeHeader($domain);
            }
        };
        $this->runCommand($command);

        $result = file_get_contents($this->path . DS . 'default.pot');
        $this->assertStringStartsWith("# Custom header for default\n", $result);
        $this->assertStringContainsString('msgid "Editing this Page"', $result);
    }

    /**
     * Test a configured writer is used even if the deprecated writing methods are overridden.
     */
    public function testConfiguredWriterWinsOverLegacyWriterOverride(): void
    {
        $writer = new CollectingWriter();
        Configure::write('I18n.extract.writer', $writer);

        $command = new class extends I18nExtractCommand {
            protected function _writeHeader(string $domain): string
            {
                return 'never used';
            }
        };
        $this->runCommand($command);

        $this->assertFileDoesNotExist($this->path . DS . 'default.pot');
        $this->assertNotNull($writer->catalog);
    }

    /**
     * Test messages of extractors pass through `_addTranslation()`.
     */
    public function testExtractorMessagesUseAddTranslation(): void
    {
        Configure::write('I18n.extract.extractors', [LineExtractor::class]);

        $command = new class extends I18nExtractCommand {
            protected function _addTranslation(string $domain, string $msgid, array $details = []): void
            {
                if ($domain === 'my_domain') {
                    return;
                }
                parent::_addTranslation($domain, $msgid, $details);
            }
        };
        $this->runCommand($command, ['--paths=' . TEST_APP . 'templates' . DS . 'I18nExtract']);

        $this->assertFileExists($this->path . DS . 'default.pot');
        $this->assertFileDoesNotExist($this->path . DS . 'my_domain.pot');
    }
}
