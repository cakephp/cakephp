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
 * @since         3.0.0
 * @license       https://opensource.org/licenses/mit-license.php MIT License
 */
namespace Cake\Test\Fixture;

use Cake\TestSuite\Fixture\TestFixture;

/**
 * AuthorsTags fixture
 */
class AuthorsTagsFixture extends TestFixture
{
    /**
     * records property
     */
    public array $records = [
        ['author_id' => 3, 'tag_id' => 1],
        ['author_id' => 3, 'tag_id' => 2],
        ['author_id' => 2, 'tag_id' => 1],
        ['author_id' => 2, 'tag_id' => 3],
    ];
}
