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
namespace Cake\Core;

use Closure;

/**
 * Collects cleanup for state that must not outlive the current request or job.
 */
interface RequestScopeInterface
{
    /**
     * Run a callback when the scope ends. The last callback added runs first.
     *
     * @param \Closure(): void $callback Cleanup callback.
     */
    public function defer(Closure $callback): void;
}
