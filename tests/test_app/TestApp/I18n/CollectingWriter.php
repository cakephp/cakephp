<?php
declare(strict_types=1);

namespace TestApp\I18n;

use Cake\Command\I18n\MessageCatalog;
use Cake\Command\I18n\Writer\ConsoleIoAwareWriterInterface;
use Cake\Console\ConsoleIoInterface;

/**
 * Keeps the written catalog and options in memory.
 */
class CollectingWriter implements ConsoleIoAwareWriterInterface
{
    public ?MessageCatalog $catalog = null;

    public array $options = [];

    protected ?ConsoleIoInterface $io = null;

    public function setIo(ConsoleIoInterface $io): void
    {
        $this->io = $io;
    }

    public function write(MessageCatalog $catalog, array $options): void
    {
        $this->catalog = $catalog;
        $this->options = $options;
        $this->io?->out('Collected ' . count($catalog->getMessages()) . ' messages.');
    }
}
