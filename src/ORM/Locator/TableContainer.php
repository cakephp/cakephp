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
 * @since         5.3.0
 * @license       https://opensource.org/licenses/mit-license.php MIT License
 */
namespace Cake\ORM\Locator;

use Cake\ORM\Table;
use Cake\ORM\TableRegistry;
use Psr\Container\ContainerInterface;

/**
 * Dependency injection container for Tables. Will create Tables
 * as if fetchTable() was called with default options.
 *
 * Register as a delegate in your Application::services() function.
 * `Cake\Container\Container` enables auto-wiring by default, which resolves
 * any existing class by reflection before other delegates are checked -
 * call `$container->disableAutoWiring()` first if you want this delegate
 * to take priority for `*Table` classes over bare reflection.
 */
class TableContainer implements ContainerInterface
{
    use LocatorAwareTrait;

    /**
     * Follow changes to the global locator unless an explicit locator was supplied.
     */
    public function getTableLocator(): LocatorInterface
    {
        return $this->tableLocator ?? TableRegistry::getTableLocator();
    }

    /**
     * @inheritDoc
     */
    public function get(string $id): Table
    {
        return $this->fetchTable($id);
    }

    /**
     * @inheritDoc
     */
    public function has(string $id): bool
    {
        return str_ends_with($id, 'Table') && is_subclass_of($id, Table::class);
    }
}
