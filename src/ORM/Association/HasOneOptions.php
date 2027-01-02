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
use Cake\ORM\AssociationOptions;
use Cake\ORM\Enum\LoadStrategy;
use Cake\ORM\Locator\LocatorInterface;
use Cake\ORM\Table;
use Closure;

/**
 * Configuration for a HasOne association.
 */
class HasOneOptions extends AssociationOptions
{
    /**
     * @param array<string>|string|false|null $foreignKey Use false only for joins on belongsTo or hasOne.
     * @param array<string>|string|null $bindingKey Columns matched against the foreign key.
     * @param array<array-key, mixed> $extra Custom options for association subclasses.
     */
    public function __construct(
        ?string $className = null,
        array|string|false|null $foreignKey = null,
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
