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

use Cake\Console\ConsoleIoInterface;

/**
 * A writer that reports progress and/or asks the user questions.
 */
interface ConsoleIoAwareWriterInterface extends WriterInterface
{
    /**
     * Set the console IO used for output and user interaction.
     *
     * @param \Cake\Console\ConsoleIoInterface $io The console io.
     */
    public function setIo(ConsoleIoInterface $io): void;
}
