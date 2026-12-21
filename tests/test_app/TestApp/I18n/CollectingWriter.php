<?php
declare(strict_types=1);

namespace TestApp\I18n;

use Cake\Command\I18n\MessageCatalog;
use Cake\Command\I18n\Writer\WriterInterface;
use Cake\Console\ConsoleIo;

/**
 * Keeps the written catalog and options in memory.
 */
class CollectingWriter implements WriterInterface
{
    public ?MessageCatalog $catalog = null;

    public array $options = [];

    public function write(MessageCatalog $catalog, ConsoleIo $io, array $options): void
    {
        $this->catalog = $catalog;
        $this->options = $options;
        $io->out('Collected ' . count($catalog->getMessages()) . ' messages.');
    }
}
