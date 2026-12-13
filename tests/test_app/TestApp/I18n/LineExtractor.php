<?php
declare(strict_types=1);

namespace TestApp\I18n;

use Cake\Command\I18n\Extractor\ExtractorInterface;
use Cake\Command\I18n\MessageCatalog;

/**
 * Extracts messages from lines like `__dn|domain|singular|plural` in `*.i18n.txt` files.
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
            if (!str_starts_with($line, '__')) {
                continue;
            }
            $arguments = explode('|', rtrim($line, "\r"));
            $function = array_shift($arguments);
            $catalog->addFromFunction($function, $arguments, $file, $index + 1);
        }
    }
}
