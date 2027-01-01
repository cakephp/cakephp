<?php
declare(strict_types=1);

namespace TestApp\Command;

use Cake\Command\Command;
use Cake\Console\Attribute\AsCommand;
use Cake\Console\ConsoleOptionParser;

/**
 * Command fixture for console integration tests.
 */
#[AsCommand('integration')]
class IntegrationCommand extends Command
{
    public function execute(): void
    {
        $this->io->out('arg: ' . $this->args->getArgument('arg'));
        $this->io->out('opt: ' . $this->args->getOption('opt'));
    }

    protected function buildOptionParser(ConsoleOptionParser $parser): ConsoleOptionParser
    {
        $parser
            ->addArgument('arg', [
                'required' => true,
            ])
            ->addOption('opt', [
                'short' => 'o',
            ]);

        return $parser;
    }
}
