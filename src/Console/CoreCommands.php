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
 * @since         6.0.0
 * @license       https://opensource.org/licenses/mit-license.php MIT License
 */
namespace Cake\Console;

/**
 * Registers built-in framework commands without filesystem discovery.
 *
 * @internal
 */
class CoreCommands
{
    /**
     * These commands ship with the full framework and may be absent from standalone Console installations.
     *
     * @var list<string>
     */
    protected const array CLASSES = [
        'AttributesInspectCommand',
        'AttributesListCommand',
        'AttributesWarmCommand',
        'CacheClearCommand',
        'CacheClearGroupCommand',
        'CacheClearallCommand',
        'CacheListCommand',
        'CompletionCommand',
        'CounterCacheCommand',
        'I18nCommand',
        'I18nExtractCommand',
        'I18nInitCommand',
        'PluginAssetsCopyCommand',
        'PluginAssetsRemoveCommand',
        'PluginAssetsSymlinkCommand',
        'PluginListCommand',
        'PluginLoadCommand',
        'PluginLoadedCommand',
        'PluginUnloadCommand',
        'RoutesCheckCommand',
        'RoutesCommand',
        'RoutesGenerateCommand',
        'SchemacacheBuildCommand',
        'SchemacacheClearCommand',
        'ServerCommand',
        'VersionCommand',
    ];

    /**
     * Add core commands while preserving explicitly registered names.
     *
     * @param \Cake\Console\CommandCollection $commands Command registry.
     */
    public static function addTo(CommandCollection $commands): CommandCollection
    {
        foreach (static::CLASSES as $shortName) {
            $class = 'Cake\Command\\' . $shortName;
            if (!is_subclass_of($class, BaseCommand::class)) {
                continue;
            }
            $name = $class::defaultName();
            if (!$commands->has($name)) {
                $commands->add($name, $class);
            }
        }

        return $commands;
    }
}
