<?php
declare(strict_types=1);

/**
 * A set of 'mocks' that replace the PHP global functions to aid testing.
 */
namespace Cake\Http;

use Cake\Test\TestCase\Http\MockHeaders;

function headers_sent(?string &$file = null, ?int &$line = null): bool
{
    return MockHeaders::$headers === null;
}

function header(string $header, bool $replace = true, int $response_code = 0): void
{
    if (MockHeaders::$headers !== null) {
        MockHeaders::$headers[] = $header;
    }
}
