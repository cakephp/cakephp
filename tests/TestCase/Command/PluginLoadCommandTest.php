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
 * @license       https://opensource.org/licenses/mit-license.php MIT License
 */
namespace Cake\Test\TestCase\Command;

use Cake\Console\CommandInterface;
use Cake\Console\TestSuite\ConsoleIntegrationTestTrait;
use Cake\Core\Plugin;
use Cake\Routing\Router;
use Cake\TestSuite\TestCase;

/**
 * PluginLoadCommandTest class.
 */
class PluginLoadCommandTest extends TestCase
{
    use ConsoleIntegrationTestTrait;
    use PluginConfigFileTrait;

    /**
     * @var string
     */
    protected $configFile;

    /**
     * @var string
     */
    protected $originalContent;

    /**
     * setUp method
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->configFile = CONFIG . 'plugins.php';
        $this->originalContent = file_get_contents($this->configFile);

        $this->setAppNamespace();
    }

    /**
     * tearDown method
     */
    protected function tearDown(): void
    {
        parent::tearDown();

        $this->writePhpFile($this->configFile, $this->originalContent);
    }

    /**
     * Test generating help succeeds
     */
    public function testHelp(): void
    {
        $this->exec('plugin load --help');
        $this->assertExitCode(CommandInterface::CODE_SUCCESS);
        $this->assertOutputContains('plugin load');
    }

    /**
     * Test loading a plugin modifies the config file
     */
    public function testLoad(): void
    {
        $this->exec('plugin load TestPlugin');
        $this->assertExitCode(CommandInterface::CODE_SUCCESS);
        Plugin::getCollection()->remove('TestPlugin');

        // Needed to not have duplicate named routes
        Router::reload();
        $this->exec('plugin load TestPluginTwo --no-bootstrap --no-console --no-middleware --no-routes --no-services');
        $this->assertExitCode(CommandInterface::CODE_SUCCESS);
        Plugin::getCollection()->remove('TestPluginTwo');

        // Needed to not have duplicate named routes
        Router::reload();
        // Remove the deprecated() wrapping when plugin class is added to TestPluginTwo
        $this->deprecated(function (): void {
            $this->exec('plugin load Company/TestPluginThree --only-debug --only-cli');
        });
        $this->assertExitCode(CommandInterface::CODE_SUCCESS);

        $config = $this->includePhpConfig($this->configFile);
        $this->assertArrayHasKey('TestPlugin', $config);
        $this->assertArrayHasKey('TestPluginTwo', $config);
        $this->assertArrayHasKey('Company/TestPluginThree', $config);
        $this->assertSame(['onlyDebug' => true, 'onlyCli' => true], $config['Company/TestPluginThree']);
        $this->assertSame(
            ['bootstrap' => false, 'console' => false, 'middleware' => false, 'routes' => false, 'services' => false],
            $config['TestPluginTwo'],
        );
    }

    public function testLoadPreservesInvalidConfigFile(): void
    {
        $contents = '<?php $plugins = ["TestPluginTwo"];';
        $this->writePhpFile($this->configFile, $contents);

        $this->exec('plugin load TestPlugin');

        $this->assertExitCode(CommandInterface::CODE_ERROR);
        $this->assertErrorContains('Failed to update `CONFIG/plugins.php`');
        $this->assertOutputNotContains('Plugin added successfully');
        $this->assertSame($contents, file_get_contents($this->configFile));
    }

    public function testLoadCreatesMissingConfigFile(): void
    {
        $this->deletePhpFile($this->configFile);

        $this->exec('plugin load TestPlugin');

        $this->assertExitCode(CommandInterface::CODE_SUCCESS);
        $this->assertSame(['TestPlugin' => []], $this->includePhpConfig($this->configFile));
    }

    /**
     * Test recommendations for keywords in composer.json
     */
    public function testLoadRecommendations(): void
    {
        $this->exec('plugin load TestPluginFour', ['y', 'y', 'y']);
        $this->assertExitCode(CommandInterface::CODE_SUCCESS);
        Plugin::getCollection()->remove('TestPluginFour');

        $config = $this->includePhpConfig($this->configFile);
        $expected = [
            'onlyDebug' => true,
            'onlyCli' => true,
            'optional' => true,
        ];
        $this->assertEquals($expected, $config['TestPluginFour']);
    }

    /**
     * Test loading an unknown plugin
     */
    public function testLoadUnknownPlugin(): void
    {
        $this->exec('plugin load NopeNotThere');
        $this->assertExitCode(CommandInterface::CODE_ERROR);
        $this->assertErrorContains('Plugin `NopeNotThere` could not be found');

        $config = $this->includePhpConfig($this->configFile);
        $this->assertArrayNotHasKey('NopeNotThere', $config);
    }

    /**
     * Test loading optional plugin
     */
    public function testLoadOptionalPlugin(): void
    {
        $this->exec('plugin load NopeNotThere --optional');

        $config = $this->includePhpConfig($this->configFile);
        $this->assertArrayHasKey('NopeNotThere', $config);
        $this->assertSame(['optional' => true], $config['NopeNotThere']);
    }
}
