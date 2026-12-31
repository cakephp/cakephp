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
 * @since         4.2.0
 * @license       https://opensource.org/licenses/mit-license.php MIT License
 */
namespace TestApp\Database\Driver;

use Cake\Database\Driver\Sqlserver;
use Cake\Datasource\ConnectionManager;
use SensitiveParameter;

class RetryDriver extends Sqlserver
{
    /**
     * @inheritDoc
     */
    protected const array RETRY_ERROR_CODES = [18_456];

    /**
     * @inheritDoc
     */
    public function __construct(#[SensitiveParameter] array $config = [])
    {
        $config += ConnectionManager::get('test')->config();
        $config['username'] = 'invalid';
        $config['password'] = '';
        parent::__construct($config);
    }

    public function getConnectRetries(): int
    {
        return $this->connectRetries;
    }

    public function enabled(): bool
    {
        return true;
    }
}
