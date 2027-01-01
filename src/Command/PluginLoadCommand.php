<?php
declare(strict_types=1);

/**
 * CakePHP(tm) : Rapid Development Framework (https://cakephp.org)
 * Copyright (c) Cake Software Foundation, Inc. (https://cakefoundation.org)
 *
 * Licensed under The MIT License
 * For full copyright and license information, please see the LICENSE.txt
 * Redistributions of files must retain the above copyright notice.
 *
 * @copyright     Copyright (c) Cake Software Foundation, Inc. (https://cakefoundation.org)
 * @link          https://cakephp.org CakePHP(tm) Project
 * @since         3.0.0
 * @license       https://opensource.org/licenses/mit-license.php MIT License
 */
namespace Cake\Command;

use Brick\VarExporter\VarExporter;
use Cake\Console\Arguments;
use Cake\Console\ConsoleIo;
use Cake\Console\ConsoleOptionParser;
use Cake\Core\Exception\MissingPluginException;
use Cake\Core\Plugin;
use Cake\Core\PluginInterface;
use Cake\Utility\Hash;

/**
 * Command for loading plugins.
 */
class PluginLoadCommand extends Command
{
    /**
     * @var array<string>
     */
    protected static array $devTags = ['dev', 'testing', 'static analysis'];

    /**
     * @var array<string>
     */
    protected static array $cliTags = ['cli', 'command line', 'shell'];

    /**
     * Config file
     */
    protected string $configFile = CONFIG . 'plugins.php';

    /**
     * @inheritDoc
     */
    public static function defaultName(): string
    {
        return 'plugin load';
    }

    /**
     * @inheritDoc
     */
    public static function getDescription(): string
    {
        return 'Command for loading plugins.';
    }

    /**
     * Execute the command
     *
     * @param \Cake\Console\Arguments $args The command arguments.
     * @param \Cake\Console\ConsoleIo $io The console io
     * @return int|null The exit code or null for success
     */
    public function execute(Arguments $args, ConsoleIo $io): ?int
    {
        $plugin = (string)$args->getArgument('plugin');
        $options = [];
        if ($args->getOption('only-debug')) {
            $options['onlyDebug'] = true;
        }
        if ($args->getOption('only-cli')) {
            $options['onlyCli'] = true;
        }
        if ($args->getOption('optional')) {
            $options['optional'] = true;
        }

        foreach (PluginInterface::VALID_HOOKS as $hook) {
            if ($args->getOption('no-' . $hook)) {
                $options[$hook] = false;
            }
        }

        $path = null;
        try {
            $path = Plugin::getCollection()->findPath($plugin);
        } catch (MissingPluginException $e) {
            if (empty($options['optional'])) {
                $io->error($e->getMessage());
                $io->error('Ensure you have the correct spelling and casing.');

                return static::CODE_ERROR;
            }
        }

        $recommendations = $path ? $this->recommendations($path) : [];
        foreach ($recommendations as $name => $v) {
            if (isset($options[$name]) && $options[$name] === $v) {
                continue;
            }

            $option = $name . ': ' . ($v ? 'true' : 'false');
            $question = 'Based on the plugin composer keywords, this seems to be `' . $option . '`. ';
            $question .= 'Do you want to change this?';
            $in = $io->askChoice($question, ['y', 'n'], 'y');
            if ($in !== 'y') {
                continue;
            }

            $options[$name] = $v;
        }

        $result = $this->modifyConfigFile($plugin, $options);
        if ($result === static::CODE_ERROR) {
            $io->error('Failed to update `CONFIG/plugins.php`');

            return $result;
        }

        $io->success('Plugin added successfully to `CONFIG/plugins.php`');

        return $result;
    }

    /**
     * Modify the plugins config file.
     *
     * @param string $plugin Plugin name.
     * @param array<string, mixed> $options Plugin options.
     */
    protected function modifyConfigFile(string $plugin, array $options): int
    {
        $config = [];
        if (file_exists($this->configFile)) {
            if (!is_readable($this->configFile)) {
                return static::CODE_ERROR;
            }
            $config = include $this->configFile;
            if (!is_array($config)) {
                return static::CODE_ERROR;
            }
            $config = Hash::normalize($config);
        }

        $config[$plugin] = $options;

        if (class_exists(VarExporter::class)) {
            $array = VarExporter::export($config, VarExporter::TRAILING_COMMA_IN_ARRAY);
        } else {
            $array = var_export($config, true);
        }

        $contents = '<?php' . "\n\n" . 'return ' . $array . ';' . "\n";
        if (file_put_contents($this->configFile, $contents)) {
            return static::CODE_SUCCESS;
        }

        return static::CODE_ERROR;
    }

    /**
     * @return array<string, bool>
     */
    protected function recommendations(string $path): array
    {
        $file = $path . 'composer.json';
        if (!file_exists($file)) {
            return [];
        }

        $content = file_get_contents($file);
        $array = $content ? json_decode($content, true) : [];
        $keywords = $array['keywords'] ?? [];
        if (!$keywords) {
            return [];
        }

        $recommendations = [];
        foreach (static::$devTags as $tag) {
            if (in_array($tag, $keywords, true)) {
                $recommendations['onlyDebug'] = true;
            }
        }
        foreach (static::$cliTags as $tag) {
            if (in_array($tag, $keywords, true)) {
                $recommendations['onlyCli'] = true;
            }
        }

        if (!empty($recommendations['onlyDebug'])) {
            $recommendations['optional'] = true;
        }

        return $recommendations;
    }

    /**
     * Get the option parser.
     *
     * @param \Cake\Console\ConsoleOptionParser $parser The option parser to update
     */
    public function buildOptionParser(ConsoleOptionParser $parser): ConsoleOptionParser
    {
        return $parser
            ->setDescription(static::getDescription())
            ->addArgument('plugin', [
                'help' => 'Name of the plugin to load. Must be in CamelCase format. Example: cake plugin load Example',
                'required' => true,
            ])
            ->addOption('only-debug', [
                'boolean' => true,
                'help' => 'Load the plugin only when `debug` is enabled.',
            ])
            ->addOption('only-cli', [
                'boolean' => true,
                'help' => 'Load the plugin only for CLI.',
            ])
            ->addOption('optional', [
                'boolean' => true,
                'help' => 'Do not throw an error if the plugin is not available.',
            ])
            ->addOption('no-bootstrap', [
                'boolean' => true,
                'help' => 'Do not run the `bootstrap()` hook.',
            ])
            ->addOption('no-console', [
                'boolean' => true,
                'help' => 'Do not run the `console()` hook.',
            ])
            ->addOption('no-middleware', [
                'boolean' => true,
                'help' => 'Do not run the `middleware()` hook.',
            ])
            ->addOption('no-routes', [
                'boolean' => true,
                'help' => 'Do not run the `routes()` hook.',
            ])
            ->addOption('no-services', [
                'boolean' => true,
                'help' => 'Do not run the `services()` hook.',
            ]);
    }
}
