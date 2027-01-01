<?php
declare(strict_types=1);

namespace Cake\Test\TestCase\Http;

/**
 * Shared by the header() and headers_sent() test doubles.
 */
class MockHeaders
{
    /**
     * A null list simulates headers that have already been sent.
     *
     * @var list<string>|null
     */
    public static ?array $headers = null;
}
