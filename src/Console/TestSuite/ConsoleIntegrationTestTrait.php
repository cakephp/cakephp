<?php
declare(strict_types=1);

/**
 * CakePHP(tm) : Rapid Development Framework (https://cakephp.org)
 * Copyright (c) Cake Software Foundation, Inc. (https://cakefoundation.org)
 *
 * Licensed under The MIT License
 * For full copyright and license information, please see the LICENSE.txt
 * Redistributions of files must retain the above copyright notice
 *
 * @copyright     Copyright (c) Cake Software Foundation, Inc. (https://cakefoundation.org)
 * @since         3.7.0
 * @license       https://www.opensource.org/licenses/mit-license.php MIT License
 */
namespace Cake\Console\TestSuite;

use Cake\Console\CommandInterface;
use Cake\Console\CommandRunner;
use Cake\Console\ConsoleIo;
use Cake\Console\ConsoleOutput;
use Cake\Console\Exception\StopException;
use Cake\Console\TestSuite\Constraint\ContentsContain;
use Cake\Console\TestSuite\Constraint\ContentsContainRow;
use Cake\Console\TestSuite\Constraint\ContentsEmpty;
use Cake\Console\TestSuite\Constraint\ContentsNotContain;
use Cake\Console\TestSuite\Constraint\ContentsRegExp;
use Cake\Console\TestSuite\Constraint\ExitCode;
use Cake\Core\ConsoleApplicationInterface;
use Cake\Core\TestSuite\ContainerStubTrait;
use Cake\Error\Debugger;
use Closure;
use PHPUnit\Framework\Attributes\After;

/**
 * A bundle of methods that makes testing commands
 * and shell classes easier.
 *
 * Enables you to call commands/shells with a
 * full application context.
 *
 * @require-extends \Cake\TestSuite\TestCase
 */
trait ConsoleIntegrationTestTrait
{
    use ContainerStubTrait;

    /**
     * Last exit code
     */
    protected ?int $_exitCode = null;

    /**
     * Console output stub
     *
     * @var \Cake\Console\TestSuite\StubConsoleOutput|null
     */
    protected ?StubConsoleOutput $_out = null;

    /**
     * Console error output stub
     *
     * @var \Cake\Console\TestSuite\StubConsoleOutput|null
     */
    protected ?StubConsoleOutput $_err = null;

    /**
     * Console input mock
     *
     * @var \Cake\Console\TestSuite\StubConsoleInput|null
     */
    protected ?StubConsoleInput $_in = null;

    /**
     * Factory used to create the ConsoleIo passed to commands.
     *
     * @var (\Closure(\Cake\Console\TestSuite\StubConsoleOutput, \Cake\Console\TestSuite\StubConsoleOutput, \Cake\Console\TestSuite\StubConsoleInput): \Cake\Console\ConsoleIo)|null
     */
    protected ?Closure $consoleIoFactory = null;

    /**
     * ConsoleIo used by the last `exec()` call.
     */
    protected ?ConsoleIo $consoleIo = null;

    /**
     * Runs CLI integration test
     *
     * @param string $command Command to run
     * @param array $input Input values to pass to an interactive shell
     * @throws \Cake\Console\TestSuite\MissingConsoleInputException
     * @throws \InvalidArgumentException
     */
    public function exec(string $command, array $input = []): void
    {
        $runner = $this->makeRunner();

        $this->_out ??= new StubConsoleOutput();
        $this->_err ??= new StubConsoleOutput();
        if ($this->_in === null || $input) {
            $this->_in = new StubConsoleInput($input);
        }
        $this->_out->clear();
        $this->_err->clear();

        $args = $this->commandStringToArgs("cake {$command}");
        if ($this->consoleIoFactory !== null) {
            $this->consoleIo = ($this->consoleIoFactory)($this->_out, $this->_err, $this->_in);
        } else {
            $this->consoleIo = new ConsoleIo($this->_out, $this->_err, $this->_in);
        }

        try {
            $this->_exitCode = $runner->run($args, $this->consoleIo);
        } catch (MissingConsoleInputException $e) {
            $messages = $this->_out->messages();
            if ($messages !== []) {
                $e->setQuestion($messages[count($messages) - 1]);
            }
            throw $e;
        } catch (StopException $exception) {
            $this->_exitCode = $exception->getCode();
        }
    }

    /**
     * Replace the ConsoleIo passed to commands by `exec()`.
     *
     * The factory receives the output, error output and input stubs and must
     * return a ConsoleIo that uses them, otherwise output assertions and
     * interactive input will not work:
     *
     * ```
     * $this->mockConsoleIo(function ($out, $err, $in) {
     *     $io = Mockery::mock(ConsoleIo::class, [$out, $err, $in])->makePartial();
     *     $io->shouldReceive('createFile')->andReturn(false);
     *
     *     return $io;
     * });
     * $this->exec('generate');
     * $this->assertExitError();
     * ```
     *
     * Return a `StubConsoleIo` (or a mock of it) to keep `getCreatedFiles()` working.
     * Replaces any factory set by an earlier `mockConsoleIo()` or `mockCreateFile()` call.
     *
     * @param \Closure(\Cake\Console\TestSuite\StubConsoleOutput, \Cake\Console\TestSuite\StubConsoleOutput, \Cake\Console\TestSuite\StubConsoleInput): \Cake\Console\ConsoleIo $factory
     *   ConsoleIo factory.
     * @return void
     * @since 5.5.0
     */
    public function mockConsoleIo(Closure $factory): void
    {
        $this->consoleIoFactory = $factory;
    }

    /**
     * Record files created with `ConsoleIo::createFile()` instead of writing them to disk.
     *
     * Use `getCreatedFiles()` after `exec()` to inspect the files a command created:
     *
     * ```
     * $this->mockCreateFile();
     * $this->exec('generate');
     *
     * $files = $this->getCreatedFiles();
     * $this->assertCount(2, $files);
     * ```
     *
     * Existing files are not checked, so no overwrite prompt is shown.
     * This is a shortcut for `mockConsoleIo()` returning a `StubConsoleIo`.
     *
     * @return void
     * @since 5.5.0
     */
    public function mockCreateFile(): void
    {
        $this->mockConsoleIo(function (
            StubConsoleOutput $out,
            StubConsoleOutput $err,
            StubConsoleInput $in,
        ): ConsoleIo {
            return new StubConsoleIo($out, $err, $in);
        });
    }

    /**
     * Get the files created during the last `exec()` call.
     *
     * Returns an empty list unless the ConsoleIo is a `StubConsoleIo`,
     * as set up by `mockCreateFile()`.
     *
     * @return list<array{path: string, contents: string}>
     * @since 5.5.0
     */
    public function getCreatedFiles(): array
    {
        if (!$this->consoleIo instanceof StubConsoleIo) {
            return [];
        }

        return $this->consoleIo->getCreatedFiles();
    }

    /**
     * Cleans state to get ready for the next test
     *
     * @return void
     */
    #[After]
    public function cleanupConsoleTrait(): void
    {
        $this->_exitCode = null;
        $this->_out = null;
        $this->_err = null;
        $this->_in = null;
        $this->consoleIoFactory = null;
        $this->consoleIo = null;
    }

    /**
     * Asserts shell exited with the expected code
     *
     * @param int $expected Expected exit code
     * @param string $message Failure message
     */
    public function assertExitCode(int $expected, string $message = ''): void
    {
        $this->assertThat(
            $expected,
            new ExitCode($this->_exitCode, $this->_out->messages(), $this->_err->messages()),
            $message,
        );
    }

    /**
     * Asserts shell exited with the CommandInterface::CODE_SUCCESS
     *
     * @param string $message Failure message
     */
    public function assertExitSuccess(string $message = ''): void
    {
        $this->assertThat(
            CommandInterface::CODE_SUCCESS,
            new ExitCode($this->_exitCode, $this->_out->messages(), $this->_err->messages()),
            $message,
        );
    }

    /**
     * Asserts shell exited with CommandInterface::CODE_ERROR
     *
     * @param string $message Failure message
     */
    public function assertExitError(string $message = ''): void
    {
        $this->assertThat(
            CommandInterface::CODE_ERROR,
            new ExitCode($this->_exitCode, $this->_out->messages(), $this->_err->messages()),
            $message,
        );
    }

    /**
     * Asserts that `stdout` is empty
     *
     * @param string $message The message to output when the assertion fails.
     */
    public function assertOutputEmpty(string $message = ''): void
    {
        $this->assertThat(null, new ContentsEmpty($this->_out->messages(), 'output'), $message);
    }

    /**
     * Asserts `stdout` contains expected output
     *
     * @param string $expected Expected output
     * @param string $message Failure message
     */
    public function assertOutputContains(string $expected, string $message = ''): void
    {
        $this->assertThat($expected, new ContentsContain($this->_out->messages(), 'output'), $message);
    }

    /**
     * Asserts `stdout` does not contain expected output
     *
     * @param string $expected Expected output
     * @param string $message Failure message
     */
    public function assertOutputNotContains(string $expected, string $message = ''): void
    {
        $this->assertThat($expected, new ContentsNotContain($this->_out->messages(), 'output'), $message);
    }

    /**
     * Asserts `stdout` contains expected regexp
     *
     * @param string $pattern Expected pattern
     * @param string $message Failure message
     */
    public function assertOutputRegExp(string $pattern, string $message = ''): void
    {
        $this->assertThat($pattern, new ContentsRegExp($this->_out->messages(), 'output'), $message);
    }

    /**
     * Check that a row of cells exists in the output.
     *
     * @param array $row Row of cells to ensure exist in the output.
     * @param string $message Failure message.
     */
    protected function assertOutputContainsRow(array $row, string $message = ''): void
    {
        $this->assertThat($row, new ContentsContainRow($this->_out->messages(), 'output'), $message);
    }

    /**
     * Asserts `stderr` contains expected output
     *
     * @param string $expected Expected output
     * @param string $message Failure message
     */
    public function assertErrorContains(string $expected, string $message = ''): void
    {
        $this->assertThat($expected, new ContentsContain($this->_err->messages(), 'error output'), $message);
    }

    /**
     * Asserts `stderr` contains expected regexp
     *
     * @param string $pattern Expected pattern
     * @param string $message Failure message
     */
    public function assertErrorRegExp(string $pattern, string $message = ''): void
    {
        $this->assertThat($pattern, new ContentsRegExp($this->_err->messages(), 'error output'), $message);
    }

    /**
     * Asserts that `stderr` is empty
     *
     * @param string $message The message to output when the assertion fails.
     */
    public function assertErrorEmpty(string $message = ''): void
    {
        $this->assertThat(null, new ContentsEmpty($this->_err->messages(), 'error output'), $message);
    }

    /**
     * Dump the exit code, stdout and stderr from the most recently run command
     *
     * @param resource|null $stream The stream to write to. Defaults to STDOUT
     */
    public function debugOutput($stream = null): void
    {
        $output = new ConsoleOutput($stream ?? 'php://stdout');
        if (class_exists(Debugger::class)) {
            $trace = Debugger::trace(['start' => 0, 'depth' => 1, 'format' => 'array']);
            $file = $trace[0]['file'];
            $line = $trace[0]['line'];
            $output->write("{$file} on {$line}");
        }
        $output->write('########## debugOutput() ##########');

        if ($this->_exitCode !== null) {
            $output->write('<info>Exit Code</info>');
            $output->write((string)$this->_exitCode, 2);
        }
        $output->write('<info>STDOUT</info>');
        $output->write($this->_out->messages(), 2);

        $output->write('<info>STDERR</info>');
        $output->write($this->_err->messages());
        $output->write('###################################');
    }

    /**
     * Builds the appropriate command dispatcher
     */
    protected function makeRunner(): CommandRunner
    {
        $app = $this->createApp();
        assert($app instanceof ConsoleApplicationInterface);

        return new CommandRunner($app);
    }

    /**
     * Creates an $argv array from a command string
     *
     * @param string $command Command string
     * @return array<string>
     */
    protected function commandStringToArgs(string $command): array
    {
        $charCount = strlen($command);
        $argv = [];
        $arg = '';
        $inDQuote = false;
        $inSQuote = false;
        for ($i = 0; $i < $charCount; $i++) {
            $char = substr($command, $i, 1);

            // end of argument
            if ($char === ' ' && !$inDQuote && !$inSQuote) {
                if ($arg !== '') {
                    $argv[] = $arg;
                }
                $arg = '';
                continue;
            }

            // exiting single quote
            if ($inSQuote && $char === "'") {
                $inSQuote = false;
                continue;
            }

            // exiting double quote
            if ($inDQuote && $char === '"') {
                $inDQuote = false;
                continue;
            }

            // entering double quote
            if ($char === '"' && !$inSQuote) {
                $inDQuote = true;
                continue;
            }

            // entering single quote
            if ($char === "'" && !$inDQuote) {
                $inSQuote = true;
                continue;
            }

            $arg .= $char;
        }
        $argv[] = $arg;

        return $argv;
    }
}

// phpcs:disable
class_alias(
    \Cake\Console\TestSuite\ConsoleIntegrationTestTrait::class,
    'Cake\TestSuite\ConsoleIntegrationTestTrait'
);
// phpcs:enable
