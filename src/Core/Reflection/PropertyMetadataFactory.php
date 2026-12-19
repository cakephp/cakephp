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
namespace Cake\Core\Reflection;

use ReflectionClass;

/**
 * Indexes instance property declarations for a class and its ancestors.
 *
 * @internal
 */
class PropertyMetadataFactory
{
    /**
     * Property declarations indexed by class and property name.
     *
     * @var array<class-string, array<string, non-empty-list<\ReflectionProperty>>>
     */
    protected static array $propertiesByClass = [];

    /**
     * Get instance property declarations grouped by name, most-derived first.
     *
     * Ancestor declarations are included even when private or redeclared in a subclass.
     *
     * @param class-string $className The class to reflect.
     * @return array<string, non-empty-list<\ReflectionProperty>>
     */
    public static function forClass(string $className): array
    {
        if (isset(static::$propertiesByClass[$className])) {
            return static::$propertiesByClass[$className];
        }

        $properties = [];
        for ($class = new ReflectionClass($className); $class !== false; $class = $class->getParentClass()) {
            foreach ($class->getProperties() as $property) {
                if (!$property->isStatic() && $property->getDeclaringClass()->name === $class->name) {
                    $properties[$property->name][] = $property;
                }
            }
        }

        return static::$propertiesByClass[$className] = $properties;
    }

    /**
     * Return the cached declarations for a class, or null until the class is indexed.
     *
     * @param class-string $className The class to look up.
     * @return array<string, non-empty-list<\ReflectionProperty>>|null
     */
    public static function cachedForClass(string $className): ?array
    {
        return static::$propertiesByClass[$className] ?? null;
    }
}
