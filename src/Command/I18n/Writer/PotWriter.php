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
 * @since         5.5.0
 * @license       https://opensource.org/licenses/mit-license.php MIT License
 */
namespace Cake\Command\I18n\Writer;

use Cake\Command\I18n\MessageCatalog;
use Cake\Console\ConsoleIoInterface;
use Cake\Core\Configure;
use Cake\Core\Exception\CakeException;
use Cake\Utility\Filesystem;

/**
 * Writes the extracted messages to gettext `.pot` files, one per domain.
 */
class PotWriter implements ConsoleIoAwareWriterInterface
{
    /**
     * The console io.
     */
    protected ?ConsoleIoInterface $io = null;

    /**
     * @param \Cake\Console\ConsoleIoInterface|null $io The console io.
     */
    public function __construct(?ConsoleIoInterface $io = null)
    {
        $this->io = $io;
    }

    /**
     * @inheritDoc
     */
    public function setIo(ConsoleIoInterface $io): void
    {
        $this->io = $io;
    }

    /**
     * @inheritDoc
     */
    public function write(MessageCatalog $catalog, array $options): void
    {
        $io = $this->io;
        if ($io === null) {
            throw new CakeException('`PotWriter` requires console IO. Call `setIo()` or pass it to the constructor.');
        }

        $options += [
            'output' => '',
            'merge' => false,
            'overwrite' => false,
            'location' => true,
        ];

        $this->writeFiles(
            $this->buildFiles($catalog, (bool)$options['merge'], (bool)$options['location']),
            (string)$options['output'],
            (bool)$options['overwrite'],
            $io,
        );
    }

    /**
     * Build the entries of each translation template.
     *
     * @param \Cake\Command\I18n\MessageCatalog $catalog The extracted messages.
     * @param bool $merge Whether to merge all domains into the default domain.
     * @param bool $location Whether to include file locations.
     * @return array<string, array<string, string>> Location comments indexed by domain and entry.
     */
    protected function buildFiles(MessageCatalog $catalog, bool $merge, bool $location): array
    {
        $storage = [];
        foreach ($catalog->getMessages() as $message) {
            $header = '';
            if ($location) {
                $occurrences = [];
                foreach ($message->getReferences() as $file => $lines) {
                    foreach ($lines as $line) {
                        $occurrences[] = $file . ':' . $line;
                    }
                }
                $occurrences = implode("\n#: ", $occurrences);

                $header = '#: '
                    . str_replace(DIRECTORY_SEPARATOR, '/', $occurrences)
                    . "\n";
            }

            $msgid = $this->escape($message->getMsgid());
            $plural = $message->getPlural();
            $context = $message->getContext();

            $sentence = '';
            if ($context !== null) {
                $sentence .= 'msgctxt "' . $this->escape($context) . "\"\n";
            }
            if ($plural === null) {
                $sentence .= "msgid \"{$msgid}\"\n";
                $sentence .= "msgstr \"\"\n\n";
            } else {
                $sentence .= "msgid \"{$msgid}\"\n";
                $sentence .= 'msgid_plural "' . $this->escape($plural) . "\"\n";
                $sentence .= "msgstr[0] \"\"\n";
                $sentence .= "msgstr[1] \"\"\n\n";
            }

            $domain = $message->getDomain();
            if ($domain !== 'default' && $merge) {
                $domain = 'default';
            }
            if (!isset($storage[$domain][$sentence])) {
                $storage[$domain][$sentence] = $header;
            } else {
                $storage[$domain][$sentence] .= $header;
            }
        }

        return $storage;
    }

    /**
     * Write the translation template files.
     *
     * @param array<string, array<string, string>> $storage Location comments indexed by domain and entry.
     * @param string $outputPath The output directory.
     * @param bool $overwriteAll Whether to overwrite existing files without asking.
     * @param \Cake\Console\ConsoleIoInterface $io The console io.
     */
    protected function writeFiles(array $storage, string $outputPath, bool $overwriteAll, ConsoleIoInterface $io): void
    {
        $io->out();
        foreach ($storage as $domain => $sentences) {
            $output = $this->writeHeader((string)$domain);
            $headerLength = strlen($output);
            foreach ($sentences as $sentence => $header) {
                $output .= $header . $sentence;
            }

            $filename = str_replace('/', '_', (string)$domain) . '.pot';
            $outputFile = $outputPath . $filename;

            if ($this->checkUnchanged($outputFile, $headerLength, $output)) {
                $io->out($filename . ' is unchanged. Skipping.');
                continue;
            }

            $response = '';
            while ($overwriteAll === false && file_exists($outputFile) && strtoupper($response) !== 'Y') {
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
            $fs->dumpFile($outputPath . $filename, $output);
        }
    }

    /**
     * Build the translation template header
     *
     * @param string $domain Domain
     * @return string Translation template header
     */
    protected function writeHeader(string $domain): string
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
     * Escape a string for use in a translation template.
     *
     * @param string $string The unescaped string.
     */
    protected function escape(string $string): string
    {
        return addcslashes(str_replace("\r\n", "\n", $string), "\0..\37\\\"");
    }
}
