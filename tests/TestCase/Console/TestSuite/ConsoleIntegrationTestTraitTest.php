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
 * @since         3.5.0
 * @license       https://www.opensource.org/licenses/mit-license.php MIT License
 */
namespace Cake\Test\TestCase\Console\TestSuite;

use Cake\Console\CommandInterface;
use Cake\Console\ConsoleIo;
use Cake\Console\TestSuite\ConsoleIntegrationTestTrait;
use Cake\Console\TestSuite\MissingConsoleInputException;
use Cake\Console\TestSuite\StubConsoleInput;
use Cake\Console\TestSuite\StubConsoleIo;
use Cake\Console\TestSuite\StubConsoleOutput;
use Cake\TestSuite\TestCase;
use Mockery;
use PHPUnit\Framework\AssertionFailedError;
use PHPUnit\Framework\Attributes\DataProvider;
use stdClass;

class ConsoleIntegrationTestTraitTest extends TestCase
{
    use ConsoleIntegrationTestTrait;

    /**
     * setUp
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->setAppNamespace();
    }

    /**
     * tests exec when using the command runner
     */
    public function testExecWithCommandRunner(): void
    {
        $this->exec('');

        $this->assertExitCode(CommandInterface::CODE_SUCCESS);
        $this->assertOutputContains('Available Commands');
        $this->assertExitSuccess();
    }

    /**
     * tests exec
     */
    public function testExec(): void
    {
        $this->exec('sample');

        $this->assertOutputContains('SampleCommand');
        $this->assertExitCode(CommandInterface::CODE_SUCCESS);
    }

    /**
     * tests that exec catches a StopException
     */
    public function testExecCommandWithStopException(): void
    {
        $this->exec('abort_command');
        $this->assertExitCode(127);
        $this->assertErrorContains('Command aborted');
    }

    /**
     * tests that exec with a format specifier
     */
    public function testExecCommandWithFormatSpecifier(): void
    {
        $this->exec('format_specifier_command');
        $this->assertOutputContains('format specifier');
        $this->assertExitCode(CommandInterface::CODE_SUCCESS);
    }

    /**
     * tests exec clears output
     */
    public function testExecClearsOutput(): void
    {
        $this->exec('sample');
        $this->assertOutputContains('SampleCommand');
        $this->assertExitCode(CommandInterface::CODE_SUCCESS);

        $this->exec('abort');
        $this->assertOutputNotContains('SampleCommand');
        $this->assertErrorContains('Command aborted');
        $this->assertExitCode(127);
    }

    /**
     * tests a valid core command
     */
    public function testExecCoreCommand(): void
    {
        $this->exec('routes');

        $this->assertExitCode(CommandInterface::CODE_SUCCESS);
    }

    /**
     * tests exec with an arg and an option
     */
    public function testExecWithArgsAndOption(): void
    {
        $this->exec('integration arg --opt="some string"');

        $this->assertErrorEmpty();
        $this->assertOutputContains('arg: arg');
        $this->assertOutputContains('opt: some string');
        $this->assertExitCode(CommandInterface::CODE_SUCCESS);
    }

    /**
     * tests exec with an arg and an option
     */
    public function testExecWithJsonArg(): void
    {
        $this->exec("integration '{\"key\":\"value\"}'");

        $this->assertErrorEmpty();
        $this->assertOutputContains('arg: {"key":"value"}');
        $this->assertExitCode(CommandInterface::CODE_SUCCESS);
    }

    /**
     * tests exec with missing required argument
     */
    public function testExecWithMissingRequiredArg(): void
    {
        $this->exec('integration');

        $this->assertErrorContains('Missing required argument');
        $this->assertErrorContains('`arg` argument is required');
        $this->assertExitCode(CommandInterface::CODE_ERROR);
    }

    /**
     * tests exec with input
     */
    public function testExecWithInput(): void
    {
        $this->exec('bridge', ['javascript']);

        $this->assertErrorContains('No!');
        $this->assertExitCode(CommandInterface::CODE_ERROR);
    }

    /**
     * tests exec with fewer inputs than questions
     */
    public function testExecWithMissingInput(): void
    {
        $this->expectException(MissingConsoleInputException::class);
        $this->expectExceptionMessage('no more input');
        $this->exec('bridge', ['cake']);
    }

    /**
     * tests exec with multiple inputs
     */
    public function testExecWithMultipleInput(): void
    {
        $this->exec('bridge', ['cake', 'blue']);

        $this->assertOutputContains('You may pass');
        $this->assertExitCode(CommandInterface::CODE_SUCCESS);
    }

    /**
     * tests exec with input
     */
    public function testExecWithInputOnSecondCall(): void
    {
        $this->exec('integration "test"');
        $this->assertExitCode(CommandInterface::CODE_SUCCESS);

        // This exec() call should work.
        $this->exec('bridge', ['cake', 'blue']);
        $this->assertOutputContains('You may pass');
        $this->assertExitCode(CommandInterface::CODE_SUCCESS);
    }

    public function testExecWithMockServiceDependencies(): void
    {
        $this->mockService(stdClass::class, function () {
            return json_decode('{"console-mock":true}');
        });
        $this->exec('dependency');

        $this->assertOutputContains('constructor inject: {"console-mock":true}');
        $this->assertExitCode(CommandInterface::CODE_SUCCESS);
    }

    /**
     * tests that mockCreateFile() records files instead of writing them
     */
    public function testMockCreateFile(): void
    {
        $this->mockCreateFile();
        $this->exec('create_file');

        $this->assertExitCode(CommandInterface::CODE_SUCCESS);
        $this->assertSame([
            ['path' => TMP . 'create_file_command/first.txt', 'contents' => 'first contents'],
            ['path' => TMP . 'create_file_command/second.txt', 'contents' => 'second contents'],
        ], $this->getCreatedFiles());
        $this->assertOutputContains('Wrote</success> `' . TMP . 'create_file_command/first.txt`');
        $this->assertFileDoesNotExist(TMP . 'create_file_command/first.txt');
        $this->assertFileDoesNotExist(TMP . 'create_file_command/second.txt');
    }

    /**
     * tests that getCreatedFiles() only returns files from the last exec() call
     */
    public function testGetCreatedFilesIsResetPerExec(): void
    {
        $this->mockCreateFile();
        $this->exec('create_file');
        $this->assertCount(2, $this->getCreatedFiles());

        $this->exec('sample');
        $this->assertSame([], $this->getCreatedFiles());
    }

    /**
     * tests that getCreatedFiles() is empty when file creation is not mocked
     */
    public function testGetCreatedFilesWithoutMock(): void
    {
        $this->exec('sample');

        $this->assertSame([], $this->getCreatedFiles());
    }

    /**
     * tests that mockCreateFile() is reset by cleanupConsoleTrait()
     */
    public function testMockCreateFileIsResetOnCleanup(): void
    {
        $this->mockCreateFile();
        $this->exec('create_file');
        $this->cleanupConsoleTrait();

        $this->assertSame([], $this->getCreatedFiles());
        $this->assertNull($this->_consoleIoFactory);
    }

    /**
     * tests that exec() uses the ConsoleIo created by the mockConsoleIo() factory
     */
    public function testMockConsoleIo(): void
    {
        $this->mockConsoleIo(function (
            StubConsoleOutput $out,
            StubConsoleOutput $err,
            StubConsoleInput $in,
        ): ConsoleIo {
            $io = Mockery::mock(ConsoleIo::class, [$out, $err, $in])->makePartial();
            $io->shouldReceive('createFile')->twice()->andReturn(false);

            return $io;
        });

        $this->exec('create_file');

        $this->assertExitError();
        $this->assertFileDoesNotExist(TMP . 'create_file_command/first.txt');
        $this->assertSame([], $this->getCreatedFiles());
    }

    /**
     * tests that getCreatedFiles() works with a mocked StubConsoleIo
     */
    public function testMockConsoleIoWithStubConsoleIo(): void
    {
        $this->mockConsoleIo(function (
            StubConsoleOutput $out,
            StubConsoleOutput $err,
            StubConsoleInput $in,
        ): ConsoleIo {
            $io = Mockery::mock(StubConsoleIo::class, [$out, $err, $in])->makePartial();
            $io->shouldReceive('ask')->never();

            return $io;
        });

        $this->exec('create_file');

        $this->assertExitSuccess();
        $this->assertCount(2, $this->getCreatedFiles());
    }

    /**
     * tests assertOutputRegExp assertion
     */
    public function testAssertOutputRegExp(): void
    {
        $this->exec('sample');

        $this->assertOutputRegExp('/^[A-Z]+/mi');
    }

    /**
     * tests commandStringToArgs
     */
    public function testCommandStringToArgs(): void
    {
        $result = $this->commandStringToArgs('command --something=nothing --with-spaces="quote me on that" \'quoted \"arg\"\'');
        $expected = [
            'command',
            '--something=nothing',
            '--with-spaces=quote me on that',
            'quoted \"arg\"',
        ];
        $this->assertSame($expected, $result);

        $json = json_encode(['key' => '"val"', 'this' => true]);
        $result = $this->commandStringToArgs("   --json='{$json}'");
        $expected = [
            '--json=' . $json,
        ];
        $this->assertSame($expected, $result);
    }

    /**
     * tests failure messages for assertions
     *
     * @param string $assertion Assertion method
     * @param string $message Expected failure message
     * @param string $command Command to test
     * @param mixed ...$rest
     */
    #[DataProvider('assertionFailureMessagesProvider')]
    public function testAssertionFailureMessages($assertion, $message, $command, ...$rest): void
    {
        $this->expectException(AssertionFailedError::class);
        $this->expectExceptionMessageMatches('#' . $message . '.?#sm');

        $this->exec($command);

        $this->$assertion(...$rest);
    }

    /**
     * data provider for assertion failure messages
     */
    public static function assertionFailureMessagesProvider(): array
    {
        return [
            'assertExitCode' => ['assertExitCode', 'Failed asserting that `1` matches exit code `0`', 'routes', CommandInterface::CODE_ERROR],
            'assertExitCodeOutput' => ['assertExitCode', 'STDOUT.*Route name.*STDERR', 'routes', CommandInterface::CODE_ERROR],
            'assertOutputEmpty' => ['assertOutputEmpty', 'Failed asserting that output is empty', 'routes'],
            'assertOutputContains' => ['assertOutputContains', "Failed asserting that 'missing' is in output", 'routes', 'missing'],
            'assertOutputNotContains' => ['assertOutputNotContains', "Failed asserting that 'controller' is not in output", 'routes', 'controller'],
            'assertOutputRegExp' => ['assertOutputRegExp', 'Failed asserting that `/missing/` PCRE pattern found in output', 'routes', '/missing/'],
            'assertOutputContainsRow' => ['assertOutputContainsRow', 'Failed asserting that `.*` row was in output', 'routes', ['test', 'missing']],
            'assertErrorContains' => ['assertErrorContains', "Failed asserting that 'test' is in error output", 'routes', 'test'],
            'assertErrorRegExp' => ['assertErrorRegExp', 'Failed asserting that `/test/` PCRE pattern found in error output', 'routes', '/test/'],
        ];
    }

    /**
     * Test the debugOutput helper
     */
    public function testDebugOutput(): void
    {
        $this->exec('sample');
        $temp = tempnam(TMP, 'debug-output');
        $f = fopen($temp, 'w');
        $this->debugOutput($f);

        $f = fopen($temp, 'r');
        $result = fread($f, 1024);
        $file = __FILE__;
        $line = __LINE__ - 5;

        $expected = <<<TEXT
{$file} on {$line}
########## debugOutput() ##########
Exit Code
0

STDOUT
This is the main method called from SampleCommand

STDERR

###################################

TEXT;
        $this->assertSame($expected, str_replace("\r\n", "\n", $result));
    }
}
