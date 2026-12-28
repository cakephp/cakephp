<?php
declare(strict_types=1);

namespace TestApp\Command;

use Cake\Command\Command;
use Cake\Console\Arguments;
use Cake\Console\ConsoleIo;

class CreateFileCommand extends Command
{
    public function execute(Arguments $args, ConsoleIo $io): ?int
    {
        $first = $io->createFile(TMP . 'create_file_command/first.txt', 'first contents');
        $second = $io->createFile(TMP . 'create_file_command/second.txt', 'second contents', true);

        return $first && $second ? static::CODE_SUCCESS : static::CODE_ERROR;
    }
}
