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
use LogicException;
use Throwable;

/**
 * Runs deferred cleanup at the end of a request or job.
 *
 * The code that starts the scope closes it. Everything else should depend on `RequestScopeInterface`.
 */
class RequestScope implements RequestScopeInterface
{
    /**
     * @var array<\Closure(): void>
     */
    protected array $callbacks = [];

    protected bool $closed = false;

    /**
     * Run a callback when the scope ends. The last callback added runs first.
     *
     * @param \Closure(): void $callback Cleanup callback.
     * @throws \LogicException When the scope has already ended.
     */
    public function defer(Closure $callback): void
    {
        if ($this->closed) {
            throw new LogicException('Cannot defer cleanup because the request scope has already ended.');
        }

        $this->callbacks[] = $callback;
    }

    /**
     * End the scope. Callbacks can defer more cleanup while the scope is closing.
     *
     * Every callback runs, even when an earlier one fails. The first failure is thrown afterwards.
     */
    public function close(): void
    {
        $failure = null;
        while ($this->callbacks !== []) {
            $callback = array_pop($this->callbacks);
            try {
                $callback();
            } catch (Throwable $exception) {
                $failure ??= $exception;
            }
        }
        $this->closed = true;

        if ($failure !== null) {
            throw $failure;
        }
    }
}
