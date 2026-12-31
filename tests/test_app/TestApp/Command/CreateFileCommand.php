<?php
declare(strict_types=1);

namespace TestApp\Command;

use Cake\Command\Command;

class CreateFileCommand extends Command
{
    public function execute(): ?int
    {
        $first = $this->io->createFile(TMP . 'create_file_command/first.txt', 'first contents');
        $second = $this->io->createFile(TMP . 'create_file_command/second.txt', 'second contents', true);

        return $first && $second ? static::CODE_SUCCESS : static::CODE_ERROR;
    }
}
