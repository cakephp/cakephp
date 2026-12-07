<?php
declare(strict_types=1);

namespace TestApp\Routing\Route;

use Cake\Routing\Route\Route;

/**
 * Used to expose protected methods for testing.
 */
class ProtectedRoute extends Route
{
    /**
     * @param string $url
     */
    public function innerParseExtension($url): array
    {
        return $this->parseExtension($url);
    }
}
