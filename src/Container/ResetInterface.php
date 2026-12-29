<?php
declare(strict_types=1);

namespace Cake\Container;

/**
 * A shared service that can release state between requests or jobs.
 */
interface ResetInterface
{
    public function reset(): void;
}
