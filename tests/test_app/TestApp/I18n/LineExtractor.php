<?php
declare(strict_types=1);

namespace TestApp\I18n;

use Cake\I18n\Extractor\ExtractorInterface;
use Cake\I18n\Extractor\MessageCatalog;

/**
 * Extracts messages from `*.i18n.txt` files containing one `function|arg|arg` call per line.
 */
class LineExtractor implements ExtractorInterface
{
    public function getFilePatterns(): array
    {
        return ['*.i18n.txt'];
    }

    public function extract(string $file, string $code, MessageCatalog $catalog): void
    {
        foreach (explode("\n", $code) as $index => $line) {
            if (trim($line) === '') {
                continue;
            }
            $arguments = explode('|', rtrim($line, "\r"));
            $function = array_shift($arguments);
            $catalog->addFromFunction($function, $arguments, line: $index + 1);
        }
    }
}
