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
 * @since         6.0.0
 * @license       https://opensource.org/licenses/mit-license.php MIT License
 */
namespace Cake\ORM\Association;

use Cake\Database\Enum\JoinType;
use Cake\Database\ExpressionInterface;
use Cake\ORM\AssociationOptions;
use Cake\ORM\Enum\LoadStrategy;
use Cake\ORM\Enum\SaveStrategy;
use Cake\ORM\Locator\LocatorInterface;
use Cake\ORM\Table;
use Closure;

/**
 * Configuration for a HasMany association.
 */
class HasManyOptions extends AssociationOptions
{
    /**
     * @param array<string>|string|null $foreignKey Foreign key columns.
     * @param array<string>|string|null $bindingKey Columns matched against the foreign key.
     * @param \Cake\Database\ExpressionInterface|\Closure|array<\Cake\Database\ExpressionInterface|string>|string|null $sort Order for associated records.
     * @param array<array-key, mixed> $extra Custom options for association subclasses.
     */
    public function __construct(
        ?string $className = null,
        array|string|null $foreignKey = null,
        array|string|null $bindingKey = null,
        Closure|array|null $conditions = null,
        ?string $propertyName = null,
        ?LoadStrategy $strategy = null,
        array|string|null $finder = null,
        ?JoinType $joinType = null,
        ?Table $targetTable = null,
        ?LocatorInterface $tableLocator = null,
        public ?bool $dependent = null,
        public ?bool $cascadeCallbacks = null,
        public ExpressionInterface|Closure|array|string|null $sort = null,
        public ?SaveStrategy $saveStrategy = null,
        array $extra = [],
    ) {
        parent::__construct(
            $className,
            $foreignKey,
            $bindingKey,
            $conditions,
            $propertyName,
            $strategy,
            $finder,
            $joinType,
            $targetTable,
            $tableLocator,
            $extra,
        );
    }
}
