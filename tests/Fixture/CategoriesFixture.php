<?php
declare(strict_types=1);

/**
 * CakePHP(tm) : Rapid Development Framework (https://cakephp.org)
 * Copyright (c) Cake Software Foundation, Inc. (https://cakefoundation.org)
 *
 * Licensed under The MIT License
 * For full copyright and license information, please see the LICENSE.txt
 * Redistributions of files must retain the above copyright notice
 *
 * @copyright     Copyright (c) Cake Software Foundation, Inc. (https://cakefoundation.org)
 * @link          https://cakephp.org CakePHP(tm) Project
 * @since         1.2.0
 * @license       https://opensource.org/licenses/mit-license.php MIT License
 */
namespace Cake\Test\Fixture;

use Cake\TestSuite\Fixture\TestFixture;

/**
 * Short description for class.
 */
class CategoriesFixture extends TestFixture
{
    /**
     * records property
     */
    public array $records = [
        [
            'parent_id' => 0,
            'name' => 'Category 1',
            'created' => '2007-03-18 15:30:23',
            'updated' => '2007-03-18 15:32:31',
        ],
        [
            'parent_id' => 1,
            'name' => 'Category 1.1',
            'created' => '2007-03-18 15:30:23',
            'updated' => '2007-03-18 15:32:31',
        ],
        [
            'parent_id' => 1,
            'name' => 'Category 1.2',
            'created' => '2007-03-18 15:30:23',
            'updated' => '2007-03-18 15:32:31',
        ],
        [
            'parent_id' => 0,
            'name' => 'Category 2',
            'created' => '2007-03-18 15:30:23',
            'updated' => '2007-03-18 15:32:31',
        ],
        [
            'parent_id' => 0,
            'name' => 'Category 3',
            'created' => '2007-03-18 15:30:23',
            'updated' => '2007-03-18 15:32:31',
        ],
        [
            'parent_id' => 5,
            'name' => 'Category 3.1',
            'created' => '2007-03-18 15:30:23',
            'updated' => '2007-03-18 15:32:31',
        ],
        [
            'parent_id' => 2,
            'name' => 'Category 1.1.1',
            'created' => '2007-03-18 15:30:23',
            'updated' => '2007-03-18 15:32:31',
        ],
        [
            'parent_id' => 2,
            'name' => 'Category 1.1.2',
            'created' => '2007-03-18 15:30:23',
            'updated' => '2007-03-18 15:32:31',
        ],
    ];
}
