<?php
declare(strict_types=1);

/**
 * CakePHP(tm) : Rapid Development Framework (https://cakephp.org)
 * Copyright (c) Cake Software Foundation, Inc. (https://cakefoundation.org)
 *
 * Licensed under The MIT License
 * For full copyright and license information, please see the LICENSE.txt
 * Redistributions of files must retain the above copyright notice.
 *
 * @copyright     Copyright (c) Cake Software Foundation, Inc. (https://cakefoundation.org)
 * @link          https://cakephp.org CakePHP(tm) Project
 * @since         1.2.0
 * @license       https://opensource.org/licenses/mit-license.php MIT License
 */
namespace Cake\Command;

use Cake\Command\I18n\Extractor\EnumLabelAttributeExtractor;
use Cake\Command\I18n\Extractor\ExtractorInterface;
use Cake\Command\I18n\Extractor\PhpTranslationFunctionExtractor;
use Cake\Command\I18n\MessageCatalog;
use Cake\Command\I18n\Writer\ConsoleIoAwareWriterInterface;
use Cake\Command\I18n\Writer\PotWriter;
use Cake\Command\I18n\Writer\WriterInterface;
use Cake\Console\Arguments;
use Cake\Console\ConsoleIo;
use Cake\Console\ConsoleOptionParser;
use Cake\Console\Helper\ProgressHelper;
use Cake\Core\App;
use Cake\Core\Configure;
use Cake\Core\Exception\CakeException;
use Cake\Core\Plugin;
use Cake\Database\Type\Attribute\Label;
use Cake\Utility\Filesystem;
use Cake\Utility\Fs\Finder;
use Cake\Utility\Fs\Path;
use Cake\Utility\Inflector;
use ReflectionClass;
use ReflectionMethod;
use Throwable;

/**
 * Language string extractor
 *
 * Messages are collected by extractors (see `I18n.extract.extractors`) and
 * stored by a writer (see `I18n.extract.writer`).
 */
class I18nExtractCommand extends Command
{
    /**
     * The extractors used when `I18n.extract.extractors` is not configured.
     *
     * @var list<class-string<\Cake\Command\I18n\Extractor\ExtractorInterface>>
     */
    public const DEFAULT_EXTRACTORS = [
        PhpTranslationFunctionExtractor::class,
        EnumLabelAttributeExtractor::class,
    ];

    /**
     * Paths to use when looking for strings
     *
     * @var array<string>
     */
    protected array $_paths = [];

    /**
     * Files from where to extract
     *
     * @var array<string>
     */
    protected array $_files = [];

    /**
     * Merge all domain strings into the default.pot file
     */
    protected bool $_merge = false;

    /**
     * Current file being processed
     */
    protected string $_file = '';

    /**
     * Contains all content waiting to be written
     *
     * @var array<string, mixed>
     * @deprecated 5.5.0 Only used by the deprecated `.pot` writing methods. Use `PotWriter` instead.
     */
    protected array $_storage = [];

    /**
     * Extracted tokens
     *
     * @deprecated 5.5.0 Only used by the deprecated PHP parsing methods. Use `PhpTranslationFunctionExtractor` instead.
     */
    protected array $_tokens = [];

    /**
     * Extracted strings indexed by domain.
     *
     * @var array<string, mixed>
     */
    protected array $_translations = [];

    /**
     * Destination path
     */
    protected string $_output = '';

    /**
     * An array of directories to exclude.
     *
     * @var array<string>
     */
    protected array $_exclude = [];

    /**
     * Holds whether this call should extract the CakePHP Lib messages
     */
    protected bool $_extractCore = false;

    /**
     * Displays marker error(s) if true
     */
    protected bool $_markerError = false;

    /**
     * Count number of marker errors found
     */
    protected int $_countMarkerError = 0;

    /**
     * The extractors.
     *
     * @var list<\Cake\Command\I18n\Extractor\ExtractorInterface>|null
     */
    protected ?array $extractors = null;

    /**
     * The writer, if one was set or configured.
     */
    protected ?WriterInterface $writer = null;

    /**
     * @inheritDoc
     */
    public static function defaultName(): string
    {
        return 'i18n extract';
    }

    /**
     * @inheritDoc
     */
    public static function getDescription(): string
    {
        return 'Extract i18n POT files from application source files.';
    }

    /**
     * Get the extractors.
     *
     * Uses the extractors configured in `I18n.extract.extractors`, or
     * `DEFAULT_EXTRACTORS` if none are configured. Entries can be
     * class names or extractor instances.
     *
     * @return list<\Cake\Command\I18n\Extractor\ExtractorInterface>
     * @throws \Cake\Core\Exception\CakeException When a configured extractor is invalid.
     */
    public function getExtractors(): array
    {
        if ($this->extractors !== null) {
            return $this->extractors;
        }

        $this->extractors = [];
        $extractors = Configure::read('I18n.extract.extractors') ?? static::DEFAULT_EXTRACTORS;
        foreach ((array)$extractors as $extractor) {
            if (is_string($extractor) && is_a($extractor, ExtractorInterface::class, true)) {
                $extractor = new $extractor();
            }
            if (!$extractor instanceof ExtractorInterface) {
                throw new CakeException(sprintf(
                    'Extractors configured in `I18n.extract.extractors` must implement `%s`, got `%s`.',
                    ExtractorInterface::class,
                    is_string($extractor) ? $extractor : get_debug_type($extractor),
                ));
            }
            $this->extractors[] = $extractor;
        }

        return $this->extractors;
    }

    /**
     * Set the extractors, replacing the configured ones.
     *
     * @param list<\Cake\Command\I18n\Extractor\ExtractorInterface> $extractors The extractors.
     * @return $this
     */
    public function setExtractors(array $extractors)
    {
        $this->extractors = $extractors;

        return $this;
    }

    /**
     * Get the writer.
     *
     * Uses the writer configured in `I18n.extract.writer`, or `PotWriter`
     * if none is configured. The configured value can be a class name or
     * a writer instance.
     *
     * @throws \Cake\Core\Exception\CakeException When the configured writer is invalid.
     */
    public function getWriter(): WriterInterface
    {
        if ($this->writer !== null) {
            return $this->writer;
        }

        $writer = Configure::read('I18n.extract.writer') ?? PotWriter::class;
        if (is_string($writer) && is_a($writer, WriterInterface::class, true)) {
            $writer = new $writer();
        }
        if (!$writer instanceof WriterInterface) {
            throw new CakeException(sprintf(
                'The writer configured in `I18n.extract.writer` must implement `%s`, got `%s`.',
                WriterInterface::class,
                is_string($writer) ? $writer : get_debug_type($writer),
            ));
        }

        return $this->writer = $writer;
    }

    /**
     * Set the writer, replacing the configured one.
     *
     * @param \Cake\Command\I18n\Writer\WriterInterface $writer The writer.
     * @return $this
     */
    public function setWriter(WriterInterface $writer)
    {
        $this->writer = $writer;

        return $this;
    }

    /**
     * Get the file name patterns of the files to search for translatable strings.
     *
     * @return list<string>
     */
    protected function getFilePatterns(): array
    {
        $patterns = [];
        foreach ($this->getExtractors() as $extractor) {
            $patterns = array_merge($patterns, $extractor->getFilePatterns());
        }

        return array_values(array_unique($patterns));
    }

    /**
     * Get the extractors handling a file, in configured order.
     *
     * @param string $file The file path.
     * @return list<\Cake\Command\I18n\Extractor\ExtractorInterface>
     */
    protected function getFileExtractors(string $file): array
    {
        $filename = basename($file);
        $extractors = [];
        foreach ($this->getExtractors() as $extractor) {
            foreach ($extractor->getFilePatterns() as $pattern) {
                if (Path::matches($pattern, $filename)) {
                    $extractors[] = $extractor;
                    break;
                }
            }
        }

        return $extractors;
    }

    /**
     * Method to interact with the user and get path selections.
     *
     * @param \Cake\Console\ConsoleIo $io The io instance.
     */
    protected function _getPaths(ConsoleIo $io): void
    {
        $defaultPaths = array_merge(
            [APP],
            array_values(App::path('templates')),
            ['D'], // This is required to break the loop below
        );
        $defaultPathIndex = 0;
        while (true) {
            $currentPaths = $this->_paths !== [] ? $this->_paths : ['None'];
            $message = sprintf(
                "Current paths: %s\nWhat is the path you would like to extract?\n[Q]uit [D]one",
                implode(', ', $currentPaths),
            );
            $response = $io->ask($message, $defaultPaths[$defaultPathIndex] ?? 'D');
            if (strtoupper($response) === 'Q') {
                $io->error('Extract Aborted');
                $this->abort();
            }
            if (strtoupper($response) === 'D' && count($this->_paths)) {
                $io->out();

                return;
            }
            if (strtoupper($response) === 'D') {
                $io->warning('No directories selected. Please choose a directory.');
            } elseif (is_dir($response)) {
                $this->_paths[] = $response;
                $defaultPathIndex++;
            } else {
                $io->error('The directory path you supplied was not found. Please try again.');
            }
            $io->out();
        }
    }

    /**
     * Execute the command
     *
     * @param \Cake\Console\Arguments $args The command arguments.
     * @param \Cake\Console\ConsoleIo $io The console io
     * @return int|null The exit code or null for success
     */
    public function execute(Arguments $args, ConsoleIo $io): ?int
    {
        $plugin = '';
        if ($args->getOption('exclude')) {
            $this->_exclude = explode(',', (string)$args->getOption('exclude'));
        }
        if ($args->getOption('files')) {
            $this->_files = explode(',', (string)$args->getOption('files'));
        }
        if ($args->getOption('paths')) {
            $this->_paths = explode(',', (string)$args->getOption('paths'));
        }
        if ($args->getOption('plugin')) {
            $plugin = Inflector::camelize((string)$args->getOption('plugin'));
            if ($this->_paths === []) {
                $this->_paths = [Plugin::classPath($plugin), Plugin::templatePath($plugin)];
            }
        } elseif (!$args->getOption('paths')) {
            $this->_getPaths($io);
        }

        if ($args->hasOption('extract-core')) {
            $this->_extractCore = strtolower((string)$args->getOption('extract-core')) !== 'no';
        } else {
            $response = $io->askChoice(
                'Would you like to extract the messages from the CakePHP core?',
                ['y', 'n'],
                'n',
            );
            $this->_extractCore = strtolower($response) === 'y';
        }

        if ($args->hasOption('exclude-plugins') && $this->_isExtractingApp()) {
            $this->_exclude = array_merge($this->_exclude, array_values(App::path('plugins')));
        }

        if ($this->_extractCore) {
            $this->_paths[] = CAKE;
        }

        if ($args->hasOption('output')) {
            $this->_output = (string)$args->getOption('output');
        } elseif ($args->hasOption('plugin')) {
            $this->_output = Plugin::path($plugin)
                . 'resources' . DIRECTORY_SEPARATOR
                . 'locales' . DIRECTORY_SEPARATOR;
        } else {
            $message = "What is the path you would like to output?\n[Q]uit";
            $localePaths = array_values(App::path('locales'));
            if (!$localePaths) {
                $localePaths[] = ROOT . DIRECTORY_SEPARATOR
                    . 'resources' . DIRECTORY_SEPARATOR
                    . 'locales' . DIRECTORY_SEPARATOR;
            }
            while (true) {
                $response = $io->ask(
                    $message,
                    $localePaths[0],
                );
                if (strtoupper($response) === 'Q') {
                    $io->error('Extract Aborted');

                    return static::CODE_ERROR;
                }
                if ($this->_isPathUsable($response)) {
                    $this->_output = $response . DIRECTORY_SEPARATOR;
                    break;
                }

                $io->error('');
                $io->error(
                    'The directory path you supplied was ' .
                    'not found. Please try again.',
                );
                $io->error('');
            }
        }

        if ($args->hasOption('merge')) {
            $this->_merge = strtolower((string)$args->getOption('merge')) !== 'no';
        } else {
            $io->out();
            $response = $io->askChoice(
                'Would you like to merge all domain strings into the default.pot file?',
                ['y', 'n'],
                'n',
            );
            $this->_merge = strtolower($response) === 'y';
        }

        $this->_markerError = (bool)$args->getOption('marker-error');

        if (!$this->_files) {
            $this->_searchFiles();
        }

        $this->_output = rtrim($this->_output, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
        if (!$this->_isPathUsable($this->_output)) {
            $io->error(sprintf('The output directory `%s` was not found or writable.', $this->_output));

            return static::CODE_ERROR;
        }

        $this->_extract($args, $io);

        return static::CODE_SUCCESS;
    }

    /**
     * Add a translation to the internal translations property
     *
     * Takes care of duplicate translations
     *
     * @param string $domain The domain
     * @param string $msgid The message string
     * @param array<string, mixed> $details Context and plural form if any, file and line references
     */
    protected function _addTranslation(string $domain, string $msgid, array $details = []): void
    {
        $context = $details['msgctxt'] ?? '';

        if (empty($this->_translations[$domain][$msgid][$context])) {
            $this->_translations[$domain][$msgid][$context] = [
                'msgid_plural' => false,
            ];
        }

        if (isset($details['msgid_plural'])) {
            $this->_translations[$domain][$msgid][$context]['msgid_plural'] = $details['msgid_plural'];
        }

        if (isset($details['file'])) {
            $line = $details['line'] ?? 0;
            $this->_translations[$domain][$msgid][$context]['references'][$details['file']][] = $line;
        }
    }

    /**
     * Extract text
     *
     * @param \Cake\Console\Arguments $args The Arguments instance
     * @param \Cake\Console\ConsoleIo $io The io instance
     */
    protected function _extract(Arguments $args, ConsoleIo $io): void
    {
        $io->out();
        $io->out();
        $io->out('Extracting...');
        $io->hr();
        $io->out('Paths:');
        foreach ($this->_paths as $path) {
            $io->out('   ' . $path);
        }
        $io->out('Output Directory: ' . $this->_output);
        $io->hr();
        $this->_extractTokens($args, $io);
        if ($this->useLegacyWriter()) {
            $this->_buildFiles($args);
            $this->_writeFiles($args, $io);
        } else {
            $writer = $this->getWriter();
            if ($writer instanceof ConsoleIoAwareWriterInterface) {
                $writer->setIo($io);
            }
            $writer->write($this->createCatalog(), [
                'output' => $this->_output,
                'merge' => $this->_merge,
                'overwrite' => (bool)$args->getOption('overwrite'),
                'location' => !$args->getOption('no-location'),
            ]);
        }
        $this->_paths = [];
        $this->_files = [];
        $this->_storage = [];
        $this->_translations = [];
        $this->_tokens = [];
        $io->out();
        if ($this->_countMarkerError) {
            $io->error("{$this->_countMarkerError} marker error(s) detected.");
            $io->error(' => Use the --marker-error option to display errors.');
        }

        $io->out('Done.');
    }

    /**
     * Gets the option parser instance and configures it.
     *
     * @param \Cake\Console\ConsoleOptionParser $parser The parser to configure
     */
    public function buildOptionParser(ConsoleOptionParser $parser): ConsoleOptionParser
    {
        $parser->setDescription([
            static::getDescription(),
            'Source files are parsed and string literal format strings ' .
            'provided to the <info>__</info> family of functions are extracted.',
        ])->addOption('app', [
            'help' => 'Directory where your application is located.',
        ])->addOption('paths', [
            'help' => 'Comma separated list of paths that are searched for source files.',
        ])->addOption('merge', [
            'help' => 'Merge all domain strings into a single default.po file.',
            'default' => 'no',
            'choices' => ['yes', 'no'],
        ])->addOption('output', [
            'help' => 'Full path to output directory.',
        ])->addOption('files', [
            'help' => 'Comma separated list of files to parse.',
        ])->addOption('exclude-plugins', [
            'boolean' => true,
            'default' => true,
            'help' => 'Ignores all files in plugins if this command is run inside from the same app directory.',
        ])->addOption('plugin', [
            'help' => 'Extracts tokens only from the plugin specified and '
                . "puts the result in the plugin's `locales` directory.",
            'short' => 'p',
        ])->addOption('exclude', [
            'help' => 'Comma separated list of directories to exclude.' .
                ' Any path containing a path segment with the provided values will be skipped. E.g. test,vendors',
        ])->addOption('overwrite', [
            'boolean' => true,
            'default' => false,
            'help' => 'Always overwrite existing .pot files.',
        ])->addOption('extract-core', [
            'help' => 'Extract messages from the CakePHP core libraries.',
            'choices' => ['yes', 'no'],
        ])->addOption('no-location', [
            'boolean' => true,
            'default' => false,
            'help' => 'Do not write file locations for each extracted message.',
        ])->addOption('marker-error', [
            'boolean' => true,
            'default' => false,
            'help' => 'Do not display marker error.',
        ]);

        return $parser;
    }

    /**
     * Extract tokens out of all files to be processed
     *
     * @param \Cake\Console\Arguments $args The io instance
     * @param \Cake\Console\ConsoleIo $io The io instance
     */
    protected function _extractTokens(Arguments $args, ConsoleIo $io): void
    {
        $progress = $io->helper('progress');
        assert($progress instanceof ProgressHelper);
        $progress->init(['total' => count($this->_files)]);
        $isVerbose = $args->getOption('verbose');

        foreach ($this->_files as $file) {
            $this->_file = $file;
            if ($isVerbose) {
                $io->verbose(sprintf('Processing %s...', $file));
            }

            $extractors = $this->getFileExtractors($file);
            if ($extractors) {
                $code = (string)file_get_contents($file);
                foreach ($extractors as $extractor) {
                    $this->runExtractor($extractor, $file, $code);
                }
            }

            if (!$isVerbose) {
                $progress->increment(1);
                $progress->draw();
            }
        }
    }

    /**
     * Run an extractor on a file and add the found messages using `_addTranslation()`.
     *
     * The default extractors fall back to the deprecated parsing methods
     * of this class when a subclass overrides them.
     *
     * @param \Cake\Command\I18n\Extractor\ExtractorInterface $extractor The extractor.
     * @param string $file The file being processed.
     * @param string $code The file contents.
     */
    protected function runExtractor(ExtractorInterface $extractor, string $file, string $code): void
    {
        if (
            $extractor::class === PhpTranslationFunctionExtractor::class
            && $this->overridesAny(['_parse', '_getStrings', '_formatString', '_markerError'])
        ) {
            $this->legacyParse($code);

            return;
        }
        if (
            $extractor::class === EnumLabelAttributeExtractor::class
            && $this->overridesAny(['extractFileReflection', 'parseClassName'])
        ) {
            $this->extractFileReflection($file, $code);

            return;
        }

        $catalog = new MessageCatalog();
        $extractor->extract($file, $code, $catalog);

        foreach ($catalog->getMessages() as $message) {
            $details = [];
            if ($message->getPlural() !== null) {
                $details['msgid_plural'] = $this->escapeString($message->getPlural());
            }
            if ($message->getContext() !== null) {
                $details['msgctxt'] = $this->escapeString($message->getContext());
            }
            $msgid = $this->escapeString($message->getMsgid());
            $references = $message->getReferences();
            if (!$references) {
                $this->_addTranslation($message->getDomain(), $msgid, $details);
                continue;
            }
            foreach ($references as $referenceFile => $lines) {
                foreach ($lines as $line) {
                    $details['file'] = '.' . str_replace(ROOT, '', $referenceFile);
                    $details['line'] = $line;
                    $this->_addTranslation($message->getDomain(), $msgid, $details);
                }
            }
        }

        foreach ($catalog->getWarnings() as $warning) {
            $this->io->warning($warning);
        }

        foreach ($catalog->getErrors() as $error) {
            if (!str_contains($error['file'], CAKE_CORE_INCLUDE_PATH)) {
                $this->_countMarkerError++;
            }

            if ($this->_markerError) {
                $this->io->error(sprintf(
                    "Invalid marker content in %s:%s\n* %s(%s)\n",
                    $error['file'],
                    $error['line'],
                    $error['marker'],
                    $error['content'],
                ));
            }
        }
    }

    /**
     * Parse PHP code using the deprecated `_parse()` method.
     *
     * @param string $code The file contents.
     */
    private function legacyParse(string $code): void
    {
        $functions = MessageCatalog::TRANSLATION_FUNCTIONS;
        $pattern = '/(' . implode('|', array_keys($functions)) . ')\s*\(/';
        if (preg_match($pattern, $code) !== 1) {
            return;
        }

        $allTokens = token_get_all($code);

        $this->_tokens = [];
        foreach ($allTokens as $token) {
            if (!is_array($token) || ($token[0] !== T_WHITESPACE && $token[0] !== T_INLINE_HTML)) {
                $this->_tokens[] = $token;
            }
        }
        unset($allTokens);

        foreach ($functions as $functionName => $map) {
            $this->_parse($this->io, $functionName, $map);
        }
    }

    /**
     * Whether the deprecated `.pot` writing methods are overridden and no writer was set or configured.
     */
    private function useLegacyWriter(): bool
    {
        return $this->writer === null
            && Configure::read('I18n.extract.writer') === null
            && $this->overridesAny(['_buildFiles', '_store', '_writeFiles', '_writeHeader', 'checkUnchanged']);
    }

    /**
     * Whether a subclass overrides any of the given methods.
     *
     * @param list<string> $methods The method names.
     */
    private function overridesAny(array $methods): bool
    {
        foreach ($methods as $method) {
            if ((new ReflectionMethod($this, $method))->getDeclaringClass()->getName() !== self::class) {
                return true;
            }
        }

        return false;
    }

    /**
     * Create a catalog for the writer from the extracted translations.
     */
    protected function createCatalog(): MessageCatalog
    {
        $catalog = new MessageCatalog();
        foreach ($this->_translations as $domain => $translations) {
            foreach ($translations as $msgid => $contexts) {
                foreach ($contexts as $context => $details) {
                    $plural = $details['msgid_plural'] ?? false;
                    $message = $catalog->add(
                        (string)$domain,
                        stripcslashes((string)$msgid),
                        $plural === false ? null : stripcslashes((string)$plural),
                        $context === '' ? null : stripcslashes((string)$context),
                    );
                    foreach ($details['references'] ?? [] as $file => $lines) {
                        foreach ($lines as $line) {
                            $message->addReference((string)$file, (int)$line);
                        }
                    }
                }
            }
        }

        return $catalog;
    }

    /**
     * Escape a string for use in `_addTranslation()`.
     *
     * @param string $string The unescaped string.
     */
    protected function escapeString(string $string): string
    {
        return addcslashes(str_replace("\r\n", "\n", $string), "\0..\37\\\"");
    }

    /**
     * Parse tokens
     *
     * @param \Cake\Console\ConsoleIo $io The io instance
     * @param string $functionName Function name that indicates translatable string (e.g: '__')
     * @param array $map Array containing what variables it will find (e.g: domain, singular, plural)
     * @deprecated 5.5.0 Use `PhpTranslationFunctionExtractor` instead.
     */
    protected function _parse(ConsoleIo $io, string $functionName, array $map): void
    {
        $count = 0;
        $tokenCount = count($this->_tokens);

        while ($tokenCount - $count > 1) {
            $countToken = $this->_tokens[$count];
            $firstParenthesis = $this->_tokens[$count + 1];
            if (!is_array($countToken)) {
                $count++;
                continue;
            }

            [$type, $string, $line] = $countToken;
            if (($type === T_STRING) && ($string === $functionName) && ($firstParenthesis === '(')) {
                $position = $count;
                $depth = 0;

                while (!$depth) {
                    if ($this->_tokens[$position] === '(') {
                        $depth++;
                    } elseif ($this->_tokens[$position] === ')') {
                        $depth--;
                    }
                    $position++;
                }

                $mapCount = count($map);
                $strings = $this->_getStrings($position, $mapCount);

                if ($mapCount === count($strings)) {
                    $singular = '';
                    $vars = array_combine($map, $strings);
                    extract($vars);
                    $domain ??= 'default';
                    $details = [
                        'file' => $this->_file,
                        'line' => $line,
                    ];
                    $details['file'] = '.' . str_replace(ROOT, '', $details['file']);
                    if (isset($plural)) {
                        $details['msgid_plural'] = $plural;
                    }
                    if (isset($context)) {
                        $details['msgctxt'] = $context;
                    }
                    $this->_addTranslation($domain, $singular, $details);
                } else {
                    $this->_markerError($io, $this->_file, $line, $functionName, $count);
                }
            }
            $count++;
        }
    }

    /**
     * Build the translate template file contents out of obtained strings
     *
     * @param \Cake\Console\Arguments $args Console arguments
     * @deprecated 5.5.0 Use `PotWriter` or a custom `WriterInterface` implementation instead.
     */
    protected function _buildFiles(Arguments $args): void
    {
        $paths = $this->_paths;
        $paths[] = realpath(APP) . DIRECTORY_SEPARATOR;

        usort($paths, function (string $a, string $b) {
            return strlen($a) - strlen($b);
        });

        foreach ($this->_translations as $domain => $translations) {
            foreach ($translations as $msgid => $contexts) {
                foreach ($contexts as $context => $details) {
                    $plural = $details['msgid_plural'];
                    $files = $details['references'];
                    $header = '';

                    if (!$args->getOption('no-location')) {
                        $occurrences = [];
                        foreach ($files as $file => $lines) {
                            $lines = array_unique($lines);
                            foreach ($lines as $line) {
                                $occurrences[] = $file . ':' . $line;
                            }
                        }
                        $occurrences = implode("\n#: ", $occurrences);

                        $header = '#: '
                            . str_replace(DIRECTORY_SEPARATOR, '/', $occurrences)
                            . "\n";
                    }

                    $sentence = '';
                    if ($context !== '') {
                        $sentence .= "msgctxt \"{$context}\"\n";
                    }
                    if ($plural === false) {
                        $sentence .= "msgid \"{$msgid}\"\n";
                        $sentence .= "msgstr \"\"\n\n";
                    } else {
                        $sentence .= "msgid \"{$msgid}\"\n";
                        $sentence .= "msgid_plural \"{$plural}\"\n";
                        $sentence .= "msgstr[0] \"\"\n";
                        $sentence .= "msgstr[1] \"\"\n\n";
                    }

                    if ($domain !== 'default' && $this->_merge) {
                        $this->_store('default', $header, $sentence);
                    } else {
                        $this->_store($domain, $header, $sentence);
                    }
                }
            }
        }
    }

    /**
     * Prepare a file to be stored
     *
     * @param string $domain The domain
     * @param string $header The header content.
     * @param string $sentence The sentence to store.
     * @deprecated 5.5.0 Use `PotWriter` or a custom `WriterInterface` implementation instead.
     */
    protected function _store(string $domain, string $header, string $sentence): void
    {
        $this->_storage[$domain] ??= [];

        if (!isset($this->_storage[$domain][$sentence])) {
            $this->_storage[$domain][$sentence] = $header;
        } else {
            $this->_storage[$domain][$sentence] .= $header;
        }
    }

    /**
     * Write the files that need to be stored
     *
     * @param \Cake\Console\Arguments $args The command arguments.
     * @param \Cake\Console\ConsoleIo $io The console io
     * @deprecated 5.5.0 Use `PotWriter` or a custom `WriterInterface` implementation instead.
     */
    protected function _writeFiles(Arguments $args, ConsoleIo $io): void
    {
        $io->out();
        $overwriteAll = false;
        if ($args->getOption('overwrite')) {
            $overwriteAll = true;
        }
        foreach ($this->_storage as $domain => $sentences) {
            $output = $this->_writeHeader($domain);
            $headerLength = strlen($output);
            foreach ($sentences as $sentence => $header) {
                $output .= $header . $sentence;
            }

            $filename = str_replace('/', '_', $domain) . '.pot';
            $outputPath = $this->_output . $filename;

            if ($this->checkUnchanged($outputPath, $headerLength, $output)) {
                $io->out($filename . ' is unchanged. Skipping.');
                continue;
            }

            $response = '';
            while ($overwriteAll === false && file_exists($outputPath) && strtoupper($response) !== 'Y') {
                $io->out();
                $response = $io->askChoice(
                    sprintf('Error: %s already exists in this location. Overwrite? [Y]es, [N]o, [A]ll', $filename),
                    ['y', 'n', 'a'],
                    'y',
                );
                if (strtoupper($response) === 'N') {
                    $response = '';
                    while (!$response) {
                        $response = $io->ask('What would you like to name this file?', 'new_' . $filename);
                        $filename = $response;
                    }
                } elseif (strtoupper($response) === 'A') {
                    $overwriteAll = true;
                }
            }
            $fs = new Filesystem();
            $fs->dumpFile($this->_output . $filename, $output);
        }
    }

    /**
     * Build the translation template header
     *
     * @param string $domain Domain
     * @return string Translation template header
     * @deprecated 5.5.0 Use `PotWriter` or a custom `WriterInterface` implementation instead.
     */
    protected function _writeHeader(string $domain): string
    {
        $projectIdVersion = $domain === 'cake' ? 'CakePHP ' . Configure::version() : 'PROJECT VERSION';

        $output = "# LANGUAGE translation of CakePHP Application\n";
        $output .= "# Copyright YEAR NAME <EMAIL@ADDRESS>\n";
        $output .= "#\n";
        $output .= "#, fuzzy\n";
        $output .= "msgid \"\"\n";
        $output .= "msgstr \"\"\n";
        $output .= '"Project-Id-Version: ' . $projectIdVersion . "\\n\"\n";
        $output .= '"POT-Creation-Date: ' . date('Y-m-d H:iO') . "\\n\"\n";
        $output .= "\"PO-Revision-Date: YYYY-mm-DD HH:MM+ZZZZ\\n\"\n";
        $output .= "\"Last-Translator: NAME <EMAIL@ADDRESS>\\n\"\n";
        $output .= "\"Language-Team: LANGUAGE <EMAIL@ADDRESS>\\n\"\n";
        $output .= "\"MIME-Version: 1.0\\n\"\n";
        $output .= "\"Content-Type: text/plain; charset=utf-8\\n\"\n";
        $output .= "\"Content-Transfer-Encoding: 8bit\\n\"\n";
        $output .= "\"Plural-Forms: nplurals=INTEGER; plural=EXPRESSION;\\n\"\n\n";

        return $output;
    }

    /**
     * Check whether the old and new output are the same, thus unchanged
     *
     * Compares the sha1 hashes of the old and new file without header.
     *
     * @param string $oldFile The existing file.
     * @param int $headerLength The length of the file header in bytes.
     * @param string $newFileContent The content of the new file.
     * @return bool Whether the old and new file are unchanged.
     * @deprecated 5.5.0 Use `PotWriter` or a custom `WriterInterface` implementation instead.
     */
    protected function checkUnchanged(string $oldFile, int $headerLength, string $newFileContent): bool
    {
        if (!file_exists($oldFile)) {
            return false;
        }
        $oldFileContent = file_get_contents($oldFile);
        if ($oldFileContent === false) {
            throw new CakeException(sprintf('Cannot read file content of `%s`', $oldFile));
        }

        $oldChecksum = sha1(substr($oldFileContent, $headerLength));
        $newChecksum = sha1(substr($newFileContent, $headerLength));

        return $oldChecksum === $newChecksum;
    }

    /**
     * Get the strings from the position forward
     *
     * @param int $position Actual position on tokens array
     * @param int $target Number of strings to extract
     * @return array Strings extracted
     * @deprecated 5.5.0 Use `PhpTranslationFunctionExtractor` instead.
     */
    protected function _getStrings(int &$position, int $target): array
    {
        $strings = [];
        $count = 0;
        while (
            $count < $target
            && ($this->_tokens[$position] === ','
                || $this->_tokens[$position][0] === T_CONSTANT_ENCAPSED_STRING
                || $this->_tokens[$position][0] === T_LNUMBER
            )
        ) {
            $count = count($strings);
            if ($this->_tokens[$position][0] === T_CONSTANT_ENCAPSED_STRING && $this->_tokens[$position + 1] === '.') {
                $string = '';
                while (
                    $this->_tokens[$position][0] === T_CONSTANT_ENCAPSED_STRING
                    || $this->_tokens[$position] === '.'
                ) {
                    if ($this->_tokens[$position][0] === T_CONSTANT_ENCAPSED_STRING) {
                        $string .= $this->_formatString($this->_tokens[$position][1]);
                    }
                    $position++;
                }
                $strings[] = $string;
            } elseif ($this->_tokens[$position][0] === T_CONSTANT_ENCAPSED_STRING) {
                $strings[] = $this->_formatString($this->_tokens[$position][1]);
            } elseif ($this->_tokens[$position][0] === T_LNUMBER) {
                $strings[] = $this->_tokens[$position][1];
            }
            $position++;
        }

        return $strings;
    }

    /**
     * Format a string to be added as a translatable string
     *
     * @param string $string String to format
     * @return string Formatted string
     * @deprecated 5.5.0 Use `PhpTranslationFunctionExtractor` instead.
     */
    protected function _formatString(string $string): string
    {
        $quote = substr($string, 0, 1);
        $string = substr($string, 1, -1);
        if ($quote === '"') {
            $string = stripcslashes($string);
        } else {
            $string = strtr($string, ["\\'" => "'", '\\\\' => '\\']);
        }
        $string = str_replace("\r\n", "\n", $string);

        return addcslashes($string, "\0..\37\\\"");
    }

    /**
     * Indicate an invalid marker on a processed file
     *
     * @param \Cake\Console\ConsoleIo $io The io instance.
     * @param string $file File where invalid marker resides
     * @param int $line Line number
     * @param string $marker Marker found
     * @param int $count Count
     * @deprecated 5.5.0 Use `MessageCatalog::addError()` in an extractor instead.
     */
    protected function _markerError(ConsoleIo $io, string $file, int $line, string $marker, int $count): void
    {
        if (!str_contains($this->_file, CAKE_CORE_INCLUDE_PATH)) {
            $this->_countMarkerError++;
        }

        if (!$this->_markerError) {
            return;
        }

        $io->error(sprintf("Invalid marker content in %s:%s\n* %s(", $file, $line, $marker));
        $count += 2;
        $tokenCount = count($this->_tokens);
        $parenthesis = 1;

        while (($tokenCount - $count > 0) && $parenthesis) {
            if (is_array($this->_tokens[$count])) {
                $io->error($this->_tokens[$count][1], 0);
            } else {
                $io->error($this->_tokens[$count], 0);
                if ($this->_tokens[$count] === '(') {
                    $parenthesis++;
                }

                if ($this->_tokens[$count] === ')') {
                    $parenthesis--;
                }
            }
            $count++;
        }
        $io->error("\n");
    }

    /**
     * Extract Label attribute strings from a PHP file using reflection.
     *
     * @param string $file Absolute path to the file being processed.
     * @param string $code File contents.
     * @deprecated 5.5.0 Use `EnumLabelAttributeExtractor` instead.
     */
    protected function extractFileReflection(string $file, string $code): void
    {
        $fqn = $this->parseClassName($code);
        if ($fqn === null) {
            return;
        }

        try {
            // @phpstan-ignore argument.type
            $reflection = new ReflectionClass($fqn);
        } catch (Throwable $e) {
            $this->io->warning(
                sprintf('Could not reflect class/enum %s in file %s: %s', $fqn, $file, $e->getMessage()),
            );

            return;
        }

        if (!$reflection->isEnum()) {
            return;
        }

        $relativeFile = '.' . str_replace(ROOT, '', $file);

        foreach ($reflection->getReflectionConstants() as $constant) {
            if (!$constant->isEnumCase()) {
                continue;
            }

            $labelAttributes = $constant->getAttributes(Label::class);
            if (!$labelAttributes) {
                continue;
            }

            /** @var \Cake\Database\Type\Attribute\Label $label */
            $label = $labelAttributes[0]->newInstance();
            $details = [
                'file' => $relativeFile,
                'line' => 0,
                'msgctxt' => $label->context,
            ];

            $this->_addTranslation($label->domain, $label->label, $details);
        }
    }

    /**
     * Parse the fully qualified class/enum name from PHP source code.
     *
     * Uses token_get_all() to read the namespace declaration and the first
     * class or enum name without executing the file.
     *
     * @param string $code PHP source code.
     * @return string|null Fully qualified name, or null if none found.
     * @deprecated 5.5.0 Use `EnumLabelAttributeExtractor` instead.
     */
    protected function parseClassName(string $code): ?string
    {
        $tokens = token_get_all($code);
        $namespace = '';
        $waitingForNamespace = false;
        $waitingForName = false;
        $previous = null;

        foreach ($tokens as $token) {
            if (!is_array($token)) {
                continue;
            }

            [$type, $value] = $token;

            if ($type === T_WHITESPACE) {
                continue;
            }

            if ($type === T_NAMESPACE) {
                $waitingForNamespace = true;
                continue;
            }

            if ($waitingForNamespace) {
                if ($type === T_STRING || $type === T_NAME_QUALIFIED) {
                    $namespace = $value;
                }
                $waitingForNamespace = false;
                continue;
            }

            if (($type === T_ENUM || $type === T_CLASS) && $previous !== T_DOUBLE_COLON) {
                $waitingForName = true;
                continue;
            }

            if ($waitingForName && $type === T_STRING) {
                return $namespace !== '' ? $namespace . '\\' . $value : $value;
            }

            if ($waitingForName) {
                $waitingForName = false;
            }

            $previous = $type;
        }

        return null;
    }

    /**
     * Search files that may contain translatable strings
     */
    protected function _searchFiles(): void
    {
        $pattern = false;
        if ($this->_exclude) {
            $exclude = [];
            foreach ($this->_exclude as $e) {
                if (DIRECTORY_SEPARATOR !== '\\' && !str_starts_with($e, DIRECTORY_SEPARATOR)) {
                    $e = DIRECTORY_SEPARATOR . $e;
                }
                $exclude[] = preg_quote($e, '/');
            }
            $pattern = '/' . implode('|', $exclude) . '/';
        }

        foreach ($this->_paths as $path) {
            $path = realpath($path);
            if ($path === false) {
                continue;
            }
            $path .= DIRECTORY_SEPARATOR;
            $finder = (new Finder())->in($path);
            foreach ($this->getFilePatterns() as $filePattern) {
                $finder->name($filePattern);
            }
            $files = $finder->files();
            foreach ($files as $file) {
                $this->_files[] = $file->getPathname();
            }
        }
        $this->_files = array_unique($this->_files);
        sort($this->_files);
        if ($pattern) {
            $this->_files = preg_grep($pattern, $this->_files, PREG_GREP_INVERT) ?: [];
            $this->_files = array_values($this->_files);
        }
        $this->_files = array_unique($this->_files);
    }

    /**
     * Returns whether this execution is meant to extract string only from directories in folder represented by the
     * APP constant, i.e. this task is extracting strings from same application.
     */
    protected function _isExtractingApp(): bool
    {
        return $this->_paths === [APP];
    }

    /**
     * Checks whether a given path is usable for writing.
     *
     * @param string $path Path to folder
     * @return bool true if it exists and is writable, false otherwise
     */
    protected function _isPathUsable(string $path): bool
    {
        if (!is_dir($path)) {
            mkdir($path, 0777 ^ umask(), true);
        }

        return is_dir($path) && is_writable($path);
    }
}
