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
 * @since         5.5.0
 * @license       https://opensource.org/licenses/mit-license.php MIT License
 */
namespace Cake\Command\I18n\Writer;

use Cake\Command\I18n\MessageCatalog;

/**
 * Stores the messages collected by the `i18n extract` command.
 *
 * Configure the writer using the `I18n.extract.writer` configure key.
 * Defaults to `PotWriter`.
 *
 * Writers that need to print progress or ask the user questions should
 * implement `ConsoleIoAwareWriterInterface` instead.
 */
interface WriterInterface
{
    /**
     * Store the messages of the catalog.
     *
     * Options passed by the `i18n extract` command:
     *
     * - `output`: The output directory, with a trailing directory separator.
     * - `merge`: Whether to merge all domains into the default domain.
     * - `overwrite`: Whether to overwrite existing files without asking.
     * - `location`: Whether to include file locations of messages.
     *
     * Message references passed by the command use paths relative to `ROOT`, e.g. `./templates/Pages/home.php`.
     *
     * @param \Cake\Command\I18n\MessageCatalog $catalog The extracted messages.
     * @param array<string, mixed> $options The writer options.
     */
    public function write(MessageCatalog $catalog, array $options): void;
}
