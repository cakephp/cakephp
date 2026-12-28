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
 * @license       https://opensource.org/licenses/mit-license.php MIT License
 */
namespace Cake\Test\TestCase\Core\Reflection;

use Cake\Core\Reflection\PropertyMetadataFactory;
use Cake\TestSuite\TestCase;
use TestApp\Core\PropertyMetadataParent;

/**
 * Covers the reflection metadata shared by property attribute consumers.
 */
final class PropertyMetadataFactoryTest extends TestCase
{
    /**
     * Declarations include inherited private properties and order redeclarations by specificity.
     */
    public function testForClassIndexesInstancePropertyDeclarations(): void
    {
        $child = new class extends PropertyMetadataParent {
            /**
             * Redeclare the parent's title property.
             */
            protected string $title;
        };

        $properties = PropertyMetadataFactory::forClass($child::class);

        $this->assertCount(2, $properties['title']);
        $this->assertSame($child::class, $properties['title'][0]->getDeclaringClass()->name);
        $this->assertSame(PropertyMetadataParent::class, $properties['title'][1]->getDeclaringClass()->name);
        $this->assertCount(1, $properties['reference']);
        $this->assertTrue($properties['reference'][0]->isPrivate());
        $this->assertSame(PropertyMetadataParent::class, $properties['reference'][0]->getDeclaringClass()->name);
        $this->assertArrayNotHasKey('shared', $properties);
    }

    /**
     * Looking up cached declarations leaves unindexed classes cold and reuses indexed handles.
     */
    public function testForClassCachesDeclarationsByClass(): void
    {
        $child = new class extends PropertyMetadataParent {
            /**
             * A property specific to this subclass.
             */
            public string $description;
        };

        $this->assertNull(PropertyMetadataFactory::cachedForClass($child::class));

        $properties = PropertyMetadataFactory::forClass($child::class);

        $this->assertCount(1, $properties['title']);
        $this->assertSame($properties, PropertyMetadataFactory::cachedForClass($child::class));
        $this->assertSame($properties, PropertyMetadataFactory::forClass($child::class));
        $this->assertArrayNotHasKey('description', PropertyMetadataFactory::forClass(PropertyMetadataParent::class));
    }
}
