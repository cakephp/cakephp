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
 * @since         3.6.0
 * @license       https://opensource.org/licenses/mit-license.php MIT License
 */
namespace Cake\Test\TestCase\Console;

use AssertionError;
use Cake\Command\Command;
use Cake\Console\CommandFactory;
use Cake\Console\CommandFactoryInterface;
use Cake\Console\CommandHiddenInterface;
use Cake\Console\CommandInterface;
use Cake\Console\ConsoleIo;
use Cake\Console\ConsoleIoInterface;
use Cake\Console\ConsoleOptionParser;
use Cake\Console\Exception\StopException;
use Cake\Console\TestSuite\ConsoleIntegrationTestTrait;
use Cake\Console\TestSuite\StubConsoleOutput;
use Cake\Container\Container;
use Cake\ORM\Locator\TableLocator;
use Cake\ORM\Table;
use Cake\TestSuite\TestCase;
use Mockery;
use stdClass;
use TestApp\Command\AbortCommand;
use TestApp\Command\AutoLoadModelCommand;
use TestApp\Command\DemoCommand;
use TestApp\Command\DependencyCommand;
use TestApp\Command\EventsCommand;
use TestApp\Command\HiddenCommand;
use TestApp\Command\NonInteractiveCommand;

/**
 * Test case for Console\Command
 */
class CommandTest extends TestCase
{
    use ConsoleIntegrationTestTrait;

    /**
     * test orm locator is setup
     */
    public function testConstructorSetsLocator(): void
    {
        $command = new Command();
        $command->setIo($this->getMockIo(new StubConsoleOutput()));
        $result = $command->getTableLocator();
        $this->assertInstanceOf(TableLocator::class, $result);
    }

    /**
     * test loadModel is configured properly
     */
    public function testConstructorAutoLoadModel(): void
    {
        // No deprecation as AutoLoadModelCommand class defines Posts property
        $command = new AutoLoadModelCommand();
        $command->setIo($this->getMockIo(new StubConsoleOutput()));
        $this->assertInstanceOf(Table::class, $command->fetchTable());
    }

    /**
     * Test name
     */
    public function testSetName(): void
    {
        $command = new Command();
        $command->setIo($this->getMockIo(new StubConsoleOutput()));
        $this->assertSame($command, $command->setName('routes show'));
        $this->assertSame('routes show', $command->getName());
        $this->assertSame('routes', $command->getRootName());
    }

    /**
     * Test invalid name
     */
    public function testSetNameInvalid(): void
    {
        $this->expectException(AssertionError::class);
        $this->expectExceptionMessage(
            "The name 'routes_show' is missing a space. Names should look like `cake routes`",
        );

        $command = new Command();
        $command->setIo($this->getMockIo(new StubConsoleOutput()));
        $command->setName('routes_show');
    }

    /**
     * Test invalid name
     */
    public function testSetNameInvalidLeadingSpace(): void
    {
        $this->expectException(AssertionError::class);

        $command = new Command();
        $command->setIo($this->getMockIo(new StubConsoleOutput()));
        $command->setName(' routes_show');
    }

    /**
     * Test option parser fetching
     */
    public function testGetOptionParser(): void
    {
        $command = new Command();
        $command->setIo($this->getMockIo(new StubConsoleOutput()));
        $command->setName('cake routes show');
        $parser = $command->getOptionParser();
        $this->assertInstanceOf(ConsoleOptionParser::class, $parser);
        $this->assertSame('routes show', $parser->getCommand());
    }

    /**
     * Test CommandHiddenInterface is not implemented by default
     */
    public function testCommandHiddenInterfaceNotImplementedByDefault(): void
    {
        $command = new Command();
        $this->assertNotInstanceOf(CommandHiddenInterface::class, $command);
    }

    /**
     * Test CommandHiddenInterface can be implemented to hide commands
     */
    public function testCommandHiddenInterfaceImplementation(): void
    {
        $this->assertInstanceOf(CommandHiddenInterface::class, new HiddenCommand());
    }

    /**
     * Test that initialize is called.
     */
    public function testRunCallsInitialize(): void
    {
        $command = new class extends Command {
            public bool $initializeCalled = false;

            public string $someArg = '';

            public function buildOptionParser(ConsoleOptionParser $parser): ConsoleOptionParser
            {
                $parser->addArgument('someArg', ['required' => false]);

                return parent::buildOptionParser($parser);
            }

            public function initialize(): void
            {
                $this->initializeCalled = true;
                $this->someArg = $this->args->getArgument('someArg');
            }
        };
        $command->setName('cake example');
        $command->run(['something'], $this->getMockIo(new StubConsoleOutput()));
        $this->assertTrue($command->initializeCalled);
        // Make sure args are parsed and passed to initialize
        $this->assertEquals('something', $command->someArg);
    }

    /**
     * Test run() outputs help
     */
    public function testRunOutputHelp(): void
    {
        $command = new Command();
        $command->setIo($this->getMockIo(new StubConsoleOutput()));
        $command->setName('cake demo');
        $output = new StubConsoleOutput();

        $this->assertSame(
            CommandInterface::CODE_SUCCESS,
            $command->run(['-h'], $this->getMockIo($output)),
        );
        $messages = implode("\n", $output->messages());
        $this->assertStringNotContainsString('Demo', $messages);
        $this->assertStringContainsString('cake demo [-h]', $messages);
    }

    /**
     * Test run() outputs help
     */
    public function testRunOutputHelpLongOption(): void
    {
        $command = new Command();
        $command->setIo($this->getMockIo(new StubConsoleOutput()));
        $command->setName('cake demo');
        $output = new StubConsoleOutput();

        $this->assertSame(
            CommandInterface::CODE_SUCCESS,
            $command->run(['--help'], $this->getMockIo($output)),
        );
        $messages = implode("\n", $output->messages());
        $this->assertStringNotContainsString('Demo', $messages);
        $this->assertStringContainsString('cake demo [-h]', $messages);
    }

    /**
     * Test run() sets output level
     */
    public function testRunVerboseOption(): void
    {
        $command = new DemoCommand();
        $command->setIo($this->getMockIo(new StubConsoleOutput()));
        $command->setName('cake demo');
        $output = new StubConsoleOutput();

        $this->assertNull($command->run(['--verbose'], $this->getMockIo($output)));
        $messages = implode("\n", $output->messages());
        $this->assertStringContainsString('Verbose!', $messages);
        $this->assertStringContainsString('Demo Command!', $messages);
        $this->assertStringContainsString('Quiet!', $messages);
        $this->assertStringNotContainsString('cake demo [-h]', $messages);
    }

    /**
     * Test run() sets output level
     */
    public function testRunQuietOption(): void
    {
        $command = new DemoCommand();
        $command->setIo($this->getMockIo(new StubConsoleOutput()));
        $command->setName('cake demo');
        $output = new StubConsoleOutput();

        $this->assertNull($command->run(['--quiet'], $this->getMockIo($output)));
        $messages = implode("\n", $output->messages());
        $this->assertStringContainsString('Quiet!', $messages);
        $this->assertStringNotContainsString('Verbose!', $messages);
        $this->assertStringNotContainsString('Demo Command!', $messages);
    }

    /**
     * Test run() sets option parser failure
     */
    public function testRunOptionParserFailure(): void
    {
        $command = new class extends Command {
            public function getOptionParser(): ConsoleOptionParser
            {
                $parser = new ConsoleOptionParser('cake example');
                $parser->addArgument('name', ['required' => true]);

                return $parser;
            }
        };

        $output = new StubConsoleOutput();
        $result = $command->run([], $this->getMockIo($output));
        $this->assertSame(CommandInterface::CODE_ERROR, $result);

        $messages = implode("\n", $output->messages());
        $this->assertStringContainsString(
            'Error: Missing required argument. The `name` argument is required',
            $messages,
        );
    }

    /**
     * Test abort()
     */
    public function testAbort(): void
    {
        $this->expectException(StopException::class);
        $this->expectExceptionCode(1);

        $command = new Command();
        $command->setIo($this->getMockIo(new StubConsoleOutput()));
        $command->abort();
    }

    /**
     * Test abort()
     */
    public function testAbortCustomCode(): void
    {
        $this->expectException(StopException::class);
        $this->expectExceptionCode(99);

        $command = new Command();
        $command->setIo($this->getMockIo(new StubConsoleOutput()));
        $command->abort(99);
    }

    /**
     * test executeCommand with a string class
     */
    public function testExecuteCommandString(): void
    {
        $output = new StubConsoleOutput();
        $command = new Command();
        $command->setIo($this->getMockIo($output));
        $result = $command->executeCommand(DemoCommand::class, []);
        $this->assertNull($result);
        $this->assertEquals(['Quiet!', 'Demo Command!'], $output->messages());
    }

    /**
     * test executeCommand with arguments
     */
    public function testExecuteCommandArguments(): void
    {
        $output = new StubConsoleOutput();
        $command = new Command();
        $command->setIo($this->getMockIo($output));
        $command->executeCommand(DemoCommand::class, ['Jane']);
        $this->assertEquals(['Quiet!', 'Demo Command!', 'Jane'], $output->messages());
    }

    /**
     * test executeCommand with arguments
     */
    public function testExecuteCommandArgumentsOptions(): void
    {
        $output = new StubConsoleOutput();
        $command = new Command();
        $command->setIo($this->getMockIo($output));
        $command->executeCommand(DemoCommand::class, ['--quiet', 'Jane']);
        $this->assertEquals(['Quiet!'], $output->messages());
    }

    /**
     * test executeCommand with an instance
     */
    public function testExecuteCommandInstance(): void
    {
        $output = new StubConsoleOutput();
        $command = new Command();
        $command->setIo($this->getMockIo($output));
        $result = $command->executeCommand(new DemoCommand(), []);
        $this->assertNull($result);
        $this->assertEquals(['Quiet!', 'Demo Command!'], $output->messages());
    }

    /**
     * test executeCommand with an abort
     */
    public function testExecuteCommandAbort(): void
    {
        $output = new StubConsoleOutput();
        $command = new Command();
        $command->setIo($this->getMockIo($output));
        $result = $command->executeCommand(AbortCommand::class, []);
        $this->assertSame(127, $result);
        $this->assertEquals(['<error>Command aborted</error>'], $output->messages());
    }

    /**
     * Test that noninteractive commands use defaults where applicable.
     */
    public function testExecuteCommandNonInteractive(): void
    {
        $output = new StubConsoleOutput();
        $command = new Command();
        $command->setIo($this->getMockIo($output));
        $command->executeCommand(NonInteractiveCommand::class, ['--quiet']);
        $this->assertEquals(['Result: Default!'], $output->messages());
    }

    public function testExecuteCommandNoInteractionKeepsNormalOutput(): void
    {
        $output = new StubConsoleOutput();
        $command = new Command();
        $command->executeCommand(NonInteractiveCommand::class, ['--no-interaction'], $this->getMockIo($output));
        $this->assertEquals(['Result: Default!', 'Normal: Default!'], $output->messages());
    }

    public function testExecuteCommandWithDI(): void
    {
        $output = new StubConsoleOutput();
        $mockIo = $this->getMockIo($output);
        $container = new Container();
        $factory = new CommandFactory($container);

        $container->add(CommandFactoryInterface::class, $factory);
        $container->add(Command::class)
            ->addArgument(CommandFactoryInterface::class);
        $container->add(stdClass::class);
        $container->add(DependencyCommand::class)
            ->addArgument(stdClass::class);

        $command = $factory->create(Command::class);
        $command->setIo($mockIo);
        $result = $command->executeCommand(DependencyCommand::class, []);

        $this->assertSame(Command::CODE_SUCCESS, $result);
        $this->assertEquals(['Dependency Command', 'constructor inject: {}'], $output->messages());
    }

    public function testExecuteCommandWithEventHooks(): void
    {
        $output = new StubConsoleOutput();
        $command = new Command();
        $command->setIo($this->getMockIo($output));
        $command->executeCommand(EventsCommand::class, []);
        $this->assertEquals(
            [
                'beforeExecute run',
                'execute run',
                'afterExecute run',
            ],
            $output->messages(),
        );
    }

    /**
     * @param \Cake\Console\ConsoleOutput $output
     * @return \Cake\Console\ConsoleIoInterface|\Mockery\MockInterface
     */
    protected function getMockIo($output)
    {
        return Mockery::mock(ConsoleIo::class, [$output, $output, null, null])->makePartial();
    }

    /**
     * @param class-string<CommandInterface> $command
     * @return array{0: \Cake\Console\CommandInterface, 1: \Cake\Console\ConsoleIoInterface, 2: \Cake\Console\ConsoleOutput}
     */
    protected function getCommandWithMockedIo(string $command): array
    {
        $output = new StubConsoleOutput();
        $mockIo = $this->getMockIo($output);
        $container = new Container();
        $factory = new CommandFactory($container);
        $container->add($command)
            ->addArgument(ConsoleIoInterface::class);

        $command = $factory->create($command);
        $command->setIo($mockIo);

        return [$command, $mockIo, $output];
    }
}
