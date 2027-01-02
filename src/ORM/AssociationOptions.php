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
namespace Cake\ORM;

use Cake\Database\Enum\JoinType;
use Cake\ORM\Enum\LoadStrategy;
use Cake\ORM\Enum\SaveStrategy;
use Cake\ORM\Locator\LocatorInterface;
use Closure;

/**
 * Configuration supplied when defining an association.
 * Null leaves the association's own defaults and key inference in place.
 */
class AssociationOptions
{
    // Legacy arrays support these flags on every association, including belongsTo.
    public ?bool $dependent = null;

    public ?bool $cascadeCallbacks = null;

    /**
     * @param array<string>|string|false|null $foreignKey Use false only for joins on belongsTo or hasOne.
     * @param array<string>|string|null $bindingKey Columns matched against the foreign key.
     * @param array<array-key, mixed> $extra Custom options for association subclasses.
     */
    public function __construct(
        public ?string $className = null,
        public array|string|false|null $foreignKey = null,
        public array|string|null $bindingKey = null,
        public Closure|array|null $conditions = null,
        public ?string $propertyName = null,
        public ?LoadStrategy $strategy = null,
        public array|string|null $finder = null,
        public ?JoinType $joinType = null,
        public ?Table $targetTable = null,
        public ?LocatorInterface $tableLocator = null,
        public array $extra = [],
    ) {
    }

    /**
     * Fill omitted named arguments from an options array.
     *
     * @internal
     * @param array<string, mixed> $options Association options, including custom settings.
     */
    public function resolve(array $options): static
    {
        if ($options === []) {
            return $this;
        }

        $resolved = clone $this;
        $properties = get_object_vars($resolved);
        foreach ($options as $key => $value) {
            // An option literally named `extra` is itself a custom setting.
            if ($key === 'extra' || !array_key_exists($key, $properties)) {
                $resolved->extra[$key] = $value;
                continue;
            }

            // Reciprocal belongsToMany definitions historically inferred the key when passed false.
            if ($key === 'targetForeignKey' && $value === false) {
                continue;
            }

            if ($value === null) {
                continue;
            }

            $resolved->{$key} ??= match ($key) {
                'joinType' => JoinType::resolve($value),
                'strategy' => LoadStrategy::resolve($value),
                'saveStrategy' => SaveStrategy::resolve($value),
                default => $value,
            };
        }

        return $resolved;
    }
}
