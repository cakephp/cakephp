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
use Cake\TestSuite\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * PluginUnloadCommandTest class
 */
class PluginUnloadCommandTest extends TestCase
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

        Plugin::getCollection()->clear();

        $this->configFile = CONFIG . 'plugins.php';
        $this->originalContent = file_get_contents($this->configFile);

        $contents = <<<CONTENTS
        <?php
        return [
            'TestPlugin' => ['routes' => false],
            'TestPluginTwo',
            'Company/TestPluginThree'
        ];
        CONTENTS;

        $this->writePhpFile($this->configFile, $contents);

        $this->setAppNamespace();
    }

    /**
     * tearDown method
     */
    protected function tearDown(): void
    {
        parent::tearDown();

        Plugin::getCollection()->clear();
        $this->writePhpFile($this->configFile, $this->originalContent);
    }

    #[DataProvider('pluginNameProvider')]
    public function testUnload(string $plugin): void
    {
        $this->exec('plugin unload ' . $plugin);

        $this->assertExitCode(CommandInterface::CODE_SUCCESS);
        $contents = file_get_contents($this->configFile);

        $this->assertStringNotContainsString("'" . $plugin . "'", $contents);
        $this->assertStringContainsString("'Company/TestPluginThree'", $contents);
    }

    public static function pluginNameProvider(): array
    {
        return [
            ['TestPlugin'],
            ['TestPluginTwo'],
        ];
    }

    public function testUnloadNoConfigFile(): void
    {
        $this->deletePhpFile($this->configFile);

        $this->exec('plugin unload TestPlugin');
        $this->assertExitCode(CommandInterface::CODE_ERROR);
        $this->assertErrorContains('`CONFIG/plugins.php` not found or does not return an array');
    }

    public function testUnloadInvalidConfigFile(): void
    {
        $this->writePhpFile($this->configFile, '<?php return false;');

        $this->exec('plugin unload TestPlugin');
        $this->assertExitCode(CommandInterface::CODE_ERROR);
        $this->assertErrorContains('`CONFIG/plugins.php` not found or does not return an array');
    }

    public function testUnloadUnknownPlugin(): void
    {
        $this->exec('plugin unload NopeNotThere');

        $this->assertExitCode(CommandInterface::CODE_ERROR);
        $this->assertErrorContains('Plugin `NopeNotThere` could not be found');
    }
}
