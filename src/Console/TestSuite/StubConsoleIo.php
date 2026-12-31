<?php
declare(strict_types=1);

/**
 * CakePHP :  Rapid Development Framework (https://cakephp.org)
 * Copyright (c) Cake Software Foundation, Inc. (https://cakefoundation.org)
 *
 * Licensed under The MIT License
 * For full copyright and license information, please see the LICENSE.txt
 * Redistributions of files must retain the above copyright notice.
 *
 * @copyright     Copyright (c) Cake Software Foundation, Inc. (https://cakefoundation.org)
 * @link          https://cakephp.org CakePHP Project
 * @since         5.5.0
 * @license       https://opensource.org/licenses/mit-license.php MIT License
 */
namespace Cake\Console\TestSuite;

use Cake\Console\ConsoleIo;

/**
 * ConsoleIo that records created files instead of writing them to disk.
 *
 * Used by `ConsoleIntegrationTestTrait::mockCreateFile()`.
 */
class StubConsoleIo extends ConsoleIo
{
    /**
     * Files passed to createFile().
     *
     * @var list<array{path: string, contents: string}>
     */
    protected array $createdFiles = [];

    /**
     * Records the file instead of writing it to disk.
     *
     * @param string $path The path to create the file at.
     * @param string $contents The contents to put into the file.
     * @param bool $forceOverwrite Unused, as no file is written.
     * @return bool Always true.
     */
    public function createFile(string $path, string $contents, bool $forceOverwrite = false): bool
    {
        $this->out();
        $this->out("Creating file {$path}");
        $this->createdFiles[] = ['path' => $path, 'contents' => $contents];
        $this->out("<success>Wrote</success> `{$path}`");

        return true;
    }

    /**
     * Get the files passed to createFile().
     *
     * @return list<array{path: string, contents: string}>
     */
    public function getCreatedFiles(): array
    {
        return $this->createdFiles;
    }
}
