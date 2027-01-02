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
namespace Cake\Datasource;

use Cake\Core\Reflection\PropertyMetadataFactory;
use Cake\Datasource\Attribute\Guarded;
use Cake\Datasource\Attribute\Hidden;
use Cake\Datasource\Attribute\Patchable;
use Cake\Datasource\Attribute\Virtual;
use Cake\Utility\Inflector;
use ReflectionClass;
use ReflectionProperty;

/**
 * Lazily indexes field properties and accessible methods by concrete entity class.
 *
 * @phpstan-type FieldDefaults array{
 *     patchable: array<string, bool>,
 *     suppressDefaultWildcard: bool,
 *     hidden: list<string>,
 *     virtual: list<string>,
 * }
 * @internal
 */
class EntityMetadata
{
    /**
     * EntityTrait properties that must never be treated as concrete fields.
     *
     * @var array<string, true>
     */
    public const array RESTRICTED_PROPERTIES = [
        'entityState' => true,
        'dynamicFields' => true,
        'assignedProps' => true,
        'hidden' => true,
        'virtual' => true,
        'patchable' => true,
        'requireFieldPresence' => true,
    ];

    /**
     * @var array<class-string, array<string, array<string, string>>>
     */
    public private(set) static array $accessors = [];

    /**
     * Cache false for missing, static and restricted fields.
     *
     * @var array<class-string, array<string, \ReflectionProperty|false>>
     */
    private static array $properties = [];

    /**
     * Complete field maps for classes used in hydration.
     *
     * @var array<class-string, array<string, \ReflectionProperty>>
     */
    public private(set) static array $hydrationProperties = [];

    /**
     * Field defaults derived from attributes, indexed by concrete entity class.
     *
     * @var array<class-string, FieldDefaults>
     */
    public private(set) static array $fieldDefaults = [];

    /**
     * Index getters and setters under each supported field spelling.
     *
     * @param class-string $class The entity class.
     * @param list<string> $methods Methods accessible to the entity.
     * @return array<string, array<string, string>>
     */
    public static function indexAccessors(string $class, array $methods): array
    {
        $accessors = [];
        foreach ($methods as $method) {
            $prefix = substr($method, 1, 3);
            if (!str_starts_with($method, '_') || ($prefix !== 'get' && $prefix !== 'set')) {
                continue;
            }
            $field = lcfirst(substr($method, 4));
            $snakeField = Inflector::underscore($field);
            $titleField = ucfirst($field);
            $accessors[$prefix][$snakeField] = $method;
            $accessors[$prefix][$field] = $method;
            $accessors[$prefix][$titleField] = $method;
        }

        return self::$accessors[$class] = $accessors;
    }

    /**
     * Get the concrete property for a field, or false for a dynamic field.
     *
     * @param class-string $class The entity class.
     * @param string $field The field name.
     */
    public static function getProperty(string $class, string $field): ReflectionProperty|false
    {
        return self::$properties[$class][$field] ?? self::resolveProperty($class, $field);
    }

    /**
     * Reuse indexed declarations without scanning a class for a single field.
     *
     * @param class-string $class The entity class.
     * @param string $field The field name.
     */
    private static function resolveProperty(string $class, string $field): ReflectionProperty|false
    {
        if (isset(self::RESTRICTED_PROPERTIES[$field]) || !property_exists($class, $field)) {
            return self::$properties[$class][$field] = false;
        }

        $properties = PropertyMetadataFactory::cachedForClass($class);
        if ($properties !== null) {
            // The index excludes static properties but retains private declarations from ancestors.
            $property = $properties[$field][0] ?? null;
            if ($property === null || ($property->isPrivate() && $property->class !== $class)) {
                return self::$properties[$class][$field] = false;
            }

            return self::$properties[$class][$field] = $property;
        }

        $property = new ReflectionProperty($class, $field);

        return self::$properties[$class][$field] = $property->isStatic() ? false : $property;
    }

    /**
     * Index effective fields without collecting the ancestor declarations needed for attributes.
     *
     * @param class-string $class The entity class.
     * @return array<string, \ReflectionProperty>
     */
    public static function indexHydrationProperties(string $class): array
    {
        $fields = [];
        $properties = PropertyMetadataFactory::cachedForClass($class)
            ?? (new ReflectionClass($class))->getProperties();
        foreach ($properties as $entry) {
            // The attribute index also retains private and redeclared ancestor properties, child first.
            $property = is_array($entry) ? $entry[0] : $entry;
            if (isset(self::RESTRICTED_PROPERTIES[$property->name]) || $property->isStatic()) {
                continue;
            }
            if ($property->isPrivate() && $property->class !== $class) {
                continue;
            }

            $fields[$property->name] = $property;
        }

        // The complete map replaces any earlier lookups for individual fields.
        self::$properties[$class] = $fields;

        return self::$hydrationProperties[$class] = $fields;
    }

    /**
     * Resolve attribute defaults for the fields of the concrete entity class.
     *
     * @param class-string $class The concrete entity class.
     * @param class-string $traitClass The class that uses EntityTrait and provides the default wildcard.
     * @return FieldDefaults
     */
    public static function getFieldDefaults(string $class, string $traitClass): array
    {
        if (isset(self::$fieldDefaults[$class])) {
            return self::$fieldDefaults[$class];
        }

        $properties = PropertyMetadataFactory::forClass($class);
        $hasPatchable = false;
        $allowed = [];
        $guarded = [];
        $hidden = [];
        $virtual = [];
        foreach ($properties as $field => $declarations) {
            if (isset(self::RESTRICTED_PROPERTIES[$field])) {
                continue;
            }

            foreach ($declarations as $property) {
                // A private parent property can still be hydrated as a dynamic field on a subclass.
                if ($property->getAttributes(Guarded::class) !== []) {
                    $guarded[$field] = false;
                }
                if ($property->getAttributes(Hidden::class) !== []) {
                    $hidden[$field] = true;
                }

                $patchable = $property->getAttributes(Patchable::class) !== [];
                // Private parent fields still suppress the wildcard without granting access to a dynamic field.
                $hasPatchable = $hasPatchable || $patchable;
                if ($property->isPrivate() && $property->class !== $class) {
                    continue;
                }

                if ($patchable) {
                    $allowed[$field] = true;
                }
                if ($property->getAttributes(Virtual::class) !== []) {
                    $virtual[$field] = true;
                }
            }
        }

        return self::$fieldDefaults[$class] = [
            'patchable' => $guarded + $allowed,
            'suppressDefaultWildcard' => $hasPatchable && $properties['patchable'][0]->class === $traitClass,
            'hidden' => array_keys($hidden),
            'virtual' => array_keys($virtual),
        ];
    }

    /**
     * Clear cached property lookups and attribute defaults across entity classes.
     */
    public static function clearReflectionCache(): void
    {
        self::$properties = [];
        self::$hydrationProperties = [];
        self::$fieldDefaults = [];
    }
}
