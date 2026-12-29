<?php
declare(strict_types=1);

namespace TestApp\Config;

use Cake\Core\InstanceConfigTrait;
use Exception;

class ReadOnlyTestInstanceConfig
{
    use InstanceConfigTrait;

    /**
     * defaultConfig
     *
     * Some default config
     *
     * @var array
     */
    protected $defaultConfig = [
        'some' => 'string',
        'a' => [
            'nested' => 'value',
            'other' => 'value',
        ],
    ];

    /**
     * Example of how to prevent modifying config at run time
     *
     * @throws \Exception
     * @param array|string $key
     * @param mixed $value
     */
    protected function configWrite($key, $value): void
    {
        throw new Exception('This Instance is readonly');
    }
}
