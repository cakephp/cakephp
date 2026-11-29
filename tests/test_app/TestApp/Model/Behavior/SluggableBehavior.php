<?php
declare(strict_types=1);

/**
 * Behavior for binding management.
 *
 * Behavior to simplify manipulating a model's bindings when doing a find operation
 *
 * CakePHP(tm) : Rapid Development Framework (https://cakephp.org)
 * Copyright (c) Cake Software Foundation, Inc. (https://cakefoundation.org)
 *
 * Licensed under The MIT License
 * For full copyright and license information, please see the LICENSE.txt
 * Redistributions of files must retain the above copyright notice.
 *
 * @copyright     Copyright (c) Cake Software Foundation, Inc. (https://cakefoundation.org)
 * @link          https://cakephp.org CakePHP(tm) Project
 * @since         1.2.0
 * @license       https://opensource.org/licenses/mit-license.php MIT License
 */
namespace TestApp\Model\Behavior;

use Cake\Event\EventInterface;
use Cake\ORM\Behavior;
use Cake\ORM\Query\SelectQuery;
use Cake\Utility\Text;

use function Cake\Database\Expression\equals;

class SluggableBehavior extends Behavior
{
    public function beforeFind(EventInterface $event, SelectQuery $query, array $options = []): SelectQuery
    {
        $query->where(['slug' => 'test']);

        return $query;
    }

    public function findNoSlug(SelectQuery $query, array $options = []): SelectQuery
    {
        $query->where(['slug' => equals(null)]);

        return $query;
    }

    public function slugify(string $value): string
    {
        return Text::slug($value);
    }
}
