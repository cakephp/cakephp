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
use Cake\Console\ConsoleOptionParser;
use Cake\Console\Helper\ProgressHelper;
use Cake\Core\App;
use Cake\Core\Configure;
use Cake\Core\Exception\CakeException;
use Cake\Core\Plugin;
use Cake\Utility\Fs\Finder;
use Cake\Utility\Fs\Path;
use Cake\Utility\Inflector;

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
    protected array $paths = [];

    /**
     * Files from where to extract
     *
     * @var array<string>
     */
    protected array $files = [];

    /**
     * Merge all domain strings into the default.pot file
     */
    protected bool $merge = false;

    /**
     * Destination path
     */
    protected string $output = '';

    /**
     * An array of directories to exclude.
     *
     * @var array<string>
     */
    protected array $exclude = [];

    /**
     * Holds whether this call should extract the CakePHP Lib messages
     */
    protected bool $extractCore = false;

    /**
     * Displays marker error(s) if true
     */
    protected bool $markerError = false;

    /**
     * Count number of marker errors found
     */
    protected int $countMarkerError = 0;

    /**
     * The extractors.
     *
     * @var list<\Cake\Command\I18n\Extractor\ExtractorInterface>|null
     */
    protected ?array $extractors = null;

    /**
     * The writer.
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
    public function setExtractors(array $extractors): static
    {
        $this->extractors = $extractors;

        return $this;
    }

    /**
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
    public function setWriter(WriterInterface $writer): static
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
     */
    protected function getPaths(): void
    {
        $defaultPaths = array_merge(
            [APP],
            array_values(App::path('templates')),
            ['D'], // This is required to break the loop below
        );
        $defaultPathIndex = 0;
        while (true) {
            $currentPaths = $this->paths === [] ? ['None'] : $this->paths;
            $message = sprintf(
                "Current paths: %s\nWhat is the path you would like to extract?\n[Q]uit [D]one",
                implode(', ', $currentPaths),
            );
            $response = $this->io->ask($message, $defaultPaths[$defaultPathIndex] ?? 'D');
            if (strtoupper($response) === 'Q') {
                $this->io->error('Extract Aborted');
                $this->abort();
            }
            if (strtoupper($response) === 'D' && count($this->paths)) {
                $this->io->out();

                return;
            }
            if (strtoupper($response) === 'D') {
                $this->io->warning('No directories selected. Please choose a directory.');
            } elseif (is_dir($response)) {
                $this->paths[] = $response;
                $defaultPathIndex++;
            } else {
                $this->io->error('The directory path you supplied was not found. Please try again.');
            }
            $this->io->out();
        }
    }

    /**
     * Execute the command
     *
     * @return int|null The exit code or null for success
     */
    public function execute(): ?int
    {
        $plugin = '';
        if ($this->args->getOption('exclude')) {
            $this->exclude = explode(',', (string)$this->args->getOption('exclude'));
        }
        if ($this->args->getOption('files')) {
            $this->files = explode(',', (string)$this->args->getOption('files'));
        }
        if ($this->args->getOption('paths')) {
            $this->paths = explode(',', (string)$this->args->getOption('paths'));
        }
        if ($this->args->getOption('plugin')) {
            $plugin = Inflector::camelize((string)$this->args->getOption('plugin'));
            if ($this->paths === []) {
                $this->paths = [Plugin::classPath($plugin), Plugin::templatePath($plugin)];
            }
        } elseif (!$this->args->getOption('paths')) {
            $this->getPaths();
        }

        if ($this->args->hasOption('extract-core')) {
            $this->extractCore = strtolower((string)$this->args->getOption('extract-core')) !== 'no';
        } else {
            $response = $this->io->askChoice(
                'Would you like to extract the messages from the CakePHP core?',
                ['y', 'n'],
                'n',
            );
            $this->extractCore = strtolower($response) === 'y';
        }

        if ($this->args->hasOption('exclude-plugins') && $this->isExtractingApp()) {
            $this->exclude = array_merge($this->exclude, array_values(App::path('plugins')));
        }

        if ($this->extractCore) {
            $this->paths[] = CAKE;
        }

        if ($this->args->hasOption('output')) {
            $this->output = (string)$this->args->getOption('output');
        } elseif ($this->args->hasOption('plugin')) {
            $this->output =
                Plugin::path($plugin)
                . 'resources'
                . DIRECTORY_SEPARATOR
                . 'locales'
                . DIRECTORY_SEPARATOR;
        } else {
            $message = "What is the path you would like to output?\n[Q]uit";
            $localePaths = array_values(App::path('locales'));
            if ($localePaths === []) {
                $localePaths[] =
                    ROOT
                    . DIRECTORY_SEPARATOR
                    . 'resources'
                    . DIRECTORY_SEPARATOR
                    . 'locales'
                    . DIRECTORY_SEPARATOR;
            }
            while (true) {
                $response = $this->io->ask(
                    $message,
                    $localePaths[0],
                );
                if (strtoupper($response) === 'Q') {
                    $this->io->error('Extract Aborted');

                    return static::CODE_ERROR;
                }
                if ($this->isPathUsable($response)) {
                    $this->output = $response . DIRECTORY_SEPARATOR;
                    break;
                }

                $this->io->error('');
                $this->io->error(
                    'The directory path you supplied was '
                        . 'not found. Please try again.',
                );
                $this->io->error('');
            }
        }

        if ($this->args->hasOption('merge')) {
            $this->merge = strtolower((string)$this->args->getOption('merge')) !== 'no';
        } else {
            $this->io->out();
            $response = $this->io->askChoice(
                'Would you like to merge all domain strings into the default.pot file?',
                ['y', 'n'],
                'n',
            );
            $this->merge = strtolower($response) === 'y';
        }

        $this->markerError = (bool)$this->args->getOption('marker-error');

        if (!$this->files) {
            $this->searchFiles();
        }

        $this->output = rtrim($this->output, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
        if (!$this->isPathUsable($this->output)) {
            $this->io->error(sprintf('The output directory `%s` was not found or writable.', $this->output));

            return static::CODE_ERROR;
        }

        $this->extract();

        return static::CODE_SUCCESS;
    }

    /**
     * Extract text
     */
    protected function extract(): void
    {
        $this->io->out();
        $this->io->out();
        $this->io->out('Extracting...');
        $this->io->hr();
        $this->io->out('Paths:');
        foreach ($this->paths as $path) {
            $this->io->out('   ' . $path);
        }
        $this->io->out('Output Directory: ' . $this->output);
        $this->io->hr();

        $catalog = new MessageCatalog();
        $this->extractMessages($this->args, $catalog);
        $this->reportCatalogIssues($catalog);
        $writer = $this->getWriter();
        if ($writer instanceof ConsoleIoAwareWriterInterface) {
            $writer->setIo($this->io);
        }
        $writer->write($catalog, [
            'output' => $this->output,
            'merge' => $this->merge,
            'overwrite' => (bool)$this->args->getOption('overwrite'),
            'location' => !$this->args->getOption('no-location'),
        ]);

        $this->paths = [];
        $this->files = [];
        $this->io->out();
        if ($this->countMarkerError) {
            $this->io->error("{$this->countMarkerError} marker error(s) detected.");
            $this->io->error(' => Use the --marker-error option to display errors.');
        }

        $this->io->out('Done.');
    }

    /**
     * Run the extractors on all files to be processed.
     *
     * @param \Cake\Console\Arguments $args The command arguments.
     * @param \Cake\Command\I18n\MessageCatalog $catalog The catalog to collect messages in.
     */
    protected function extractMessages(Arguments $args, MessageCatalog $catalog): void
    {
        $progress = $this->io->helper('progress');
        assert($progress instanceof ProgressHelper);
        $progress->init(['total' => count($this->files)]);
        $isVerbose = $args->getOption('verbose');

        foreach ($this->files as $file) {
            if ($isVerbose) {
                $this->io->verbose(sprintf('Processing %s...', $file));
            }

            $extractors = $this->getFileExtractors($file);
            if ($extractors !== []) {
                $code = (string)file_get_contents($file);
                foreach ($extractors as $extractor) {
                    $extractor->extract($file, $code, $catalog);
                }
            }

            if (!$isVerbose) {
                $progress->increment(1);
                $progress->draw();
            }
        }
    }

    /**
     * Display the warnings and count or display the marker errors of the catalog.
     *
     * @param \Cake\Command\I18n\MessageCatalog $catalog The catalog.
     */
    protected function reportCatalogIssues(MessageCatalog $catalog): void
    {
        foreach ($catalog->getWarnings() as $warning) {
            $this->io->warning($warning);
        }

        foreach ($catalog->getErrors() as $error) {
            if (!str_contains($error['file'], CAKE_CORE_INCLUDE_PATH)) {
                $this->countMarkerError++;
            }

            if ($this->markerError) {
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
     * Gets the option parser instance and configures it.
     *
     * @param \Cake\Console\ConsoleOptionParser $parser The parser to configure
     */
    protected function buildOptionParser(ConsoleOptionParser $parser): ConsoleOptionParser
    {
        $parser->setDescription([
            static::getDescription(),
            'Source files are parsed and string literal format strings '
                . 'provided to the <info>__</info> family of functions are extracted.',
        ])
            ->addOption('app', [
                'help' => 'Directory where your application is located.',
            ])
            ->addOption('paths', [
                'help' => 'Comma separated list of paths that are searched for source files.',
            ])
            ->addOption('merge', [
                'help' => 'Merge all domain strings into a single default.po file.',
                'default' => 'no',
                'choices' => ['yes', 'no'],
            ])
            ->addOption('output', [
                'help' => 'Full path to output directory.',
            ])
            ->addOption('files', [
                'help' => 'Comma separated list of files to parse.',
            ])
            ->addOption('exclude-plugins', [
                'boolean' => true,
                'default' => true,
                'help' => 'Ignores all files in plugins if this command is run inside from the same app directory.',
            ])
            ->addOption('plugin', [
                'help' =>
                    'Extracts tokens only from the plugin specified and '
                        . "puts the result in the plugin's `locales` directory.",
                'short' => 'p',
            ])
            ->addOption('exclude', [
                'help' =>
                    'Comma separated list of directories to exclude.'
                        . ' Any path containing a path segment with the provided values will be skipped. E.g. test,vendors',
            ])
            ->addOption('overwrite', [
                'boolean' => true,
                'default' => false,
                'help' => 'Always overwrite existing .pot files.',
            ])
            ->addOption('extract-core', [
                'help' => 'Extract messages from the CakePHP core libraries.',
                'choices' => ['yes', 'no'],
            ])
            ->addOption('no-location', [
                'boolean' => true,
                'default' => false,
                'help' => 'Do not write file locations for each extracted message.',
            ])
            ->addOption('marker-error', [
                'boolean' => true,
                'default' => false,
                'help' => 'Do not display marker error.',
            ]);

        return $parser;
    }

    /**
     * Search files that may contain translatable strings
     */
    protected function searchFiles(): void
    {
        $pattern = false;
        if ($this->exclude) {
            $exclude = [];
            foreach ($this->exclude as $e) {
                if (DIRECTORY_SEPARATOR !== '\\' && !str_starts_with($e, DIRECTORY_SEPARATOR)) {
                    $e = DIRECTORY_SEPARATOR . $e;
                }
                $exclude[] = preg_quote($e, '/');
            }
            $pattern = '/' . implode('|', $exclude) . '/';
        }

        foreach ($this->paths as $path) {
            $path = realpath($path);
            if ($path === false) {
                continue;
            }
            $path .= DIRECTORY_SEPARATOR;
            $finder = new Finder()->in($path);
            foreach ($this->getFilePatterns() as $filePattern) {
                $finder->name($filePattern);
            }
            $files = $finder->files();
            foreach ($files as $file) {
                $this->files[] = $file->getPathname();
            }
        }
        $this->files = array_unique($this->files);
        sort($this->files);
        if ($pattern) {
            $this->files = preg_grep($pattern, $this->files, PREG_GREP_INVERT) ?: [];
            $this->files = array_values($this->files);
        }
        $this->files = array_unique($this->files);
    }

    /**
     * Returns whether this execution is meant to extract string only from directories in folder represented by the
     * APP constant, i.e. this task is extracting strings from same application.
     */
    protected function isExtractingApp(): bool
    {
        return $this->paths === [APP];
    }

    /**
     * Checks whether a given path is usable for writing.
     *
     * @param string $path Path to folder
     * @return bool true if it exists and is writable, false otherwise
     */
    protected function isPathUsable(string $path): bool
    {
        if (!is_dir($path)) {
            mkdir($path, 0o777 ^ umask(), true);
        }

        return is_dir($path) && is_writable($path);
    }
}
