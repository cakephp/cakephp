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
 * @since         3.0.7
 * @license       https://opensource.org/licenses/mit-license.php MIT License
 */
namespace Cake\Test\TestCase\Datasource;

use Cake\Core\Exception\CakeException;
use Cake\Datasource\RuleInvoker;
use Cake\Datasource\RulesChecker;
use Cake\ORM\Entity;
use Cake\TestSuite\TestCase;

/**
 * Tests the integration between the ORM and the domain checker
 */
class RulesCheckerTest extends TestCase
{
    /**
     * Test adding rule for create and update
     */
    public function testAddingRule(): void
    {
        $entity = new Entity([
            'name' => 'larry',
        ]);

        $rules = new RulesChecker();
        $rules->add(
            fn(): bool => false,
            'ruleName',
            errorField: 'name',
        );

        // Rules added with `add()` do not apply to delete operations
        $this->assertTrue($rules->check($entity, RulesChecker::DELETE));
        $this->assertEmpty($entity->getErrors());

        $this->assertFalse($rules->check($entity, RulesChecker::CREATE));
        $this->assertEquals(['ruleName' => 'invalid'], $entity->getError('name'));

        $entity->clean();
        $this->assertFalse($rules->check($entity, RulesChecker::UPDATE));
        $this->assertEquals(['ruleName' => 'invalid'], $entity->getError('name'));
    }

    /**
     * Test adding rule for update mode
     */
    public function testAddingRuleDeleteMode(): void
    {
        $entity = new Entity([
            'name' => 'larry',
        ]);

        $rules = new RulesChecker();
        $rules->addDelete(
            fn(): bool => false,
            'ruleName',
            errorField: 'name',
        );

        $this->assertTrue($rules->check($entity, RulesChecker::CREATE));
        $this->assertEmpty($entity->getErrors());
        $this->assertTrue($rules->check($entity, RulesChecker::UPDATE));
        $this->assertEmpty($entity->getErrors());

        $this->assertFalse($rules->check($entity, RulesChecker::DELETE));
        $this->assertEquals(['ruleName' => 'invalid'], $entity->getError('name'));
    }

    public function testAddingRuleUpdateMode(): void
    {
        $entity = new Entity([
            'name' => 'larry',
        ]);

        $rules = new RulesChecker();
        $rules->addUpdate(
            fn(): bool => false,
            'ruleName',
            errorField: 'name',
        );

        $this->assertTrue($rules->check($entity, RulesChecker::CREATE));
        $this->assertEmpty($entity->getErrors());
        $this->assertTrue($rules->check($entity, RulesChecker::DELETE));
        $this->assertEmpty($entity->getErrors());

        $this->assertFalse($rules->check($entity, RulesChecker::UPDATE));
        $this->assertEquals(['ruleName' => 'invalid'], $entity->getError('name'));
    }

    public function testAddingRuleCreateMode(): void
    {
        $entity = new Entity([
            'name' => 'larry',
        ]);

        $rules = new RulesChecker();
        $rules->addCreate(
            fn(): bool => false,
            'ruleName',
            errorField: 'name',
        );

        $this->assertTrue($rules->check($entity, RulesChecker::UPDATE));
        $this->assertEmpty($entity->getErrors());
        $this->assertTrue($rules->check($entity, RulesChecker::DELETE));
        $this->assertEmpty($entity->getErrors());

        $this->assertFalse($rules->check($entity, RulesChecker::CREATE));
        $this->assertEquals(['ruleName' => 'invalid'], $entity->getError('name'));
    }

    public function testAddingRuleWithName(): void
    {
        $entity = new Entity([
            'name' => 'larry',
        ]);

        $rules = new RulesChecker();
        $rules->add(
            fn(): bool => false,
            'ruleName',
            errorField: 'name',
        );

        $this->assertFalse($rules->check($entity, RulesChecker::CREATE));
        $this->assertEquals(['ruleName' => 'invalid'], $entity->getError('name'));
    }

    /**
     * Test that returned error messages work.
     */
    public function testAddWithErrorMessage(): void
    {
        $entity = new Entity([
            'name' => 'larry',
        ]);

        $rules = new RulesChecker();
        $rules->add(
            fn(): string => 'worst thing ever',
            errorField: 'name',
            message: 'Fallback',
        );

        $this->assertFalse($rules->check($entity, RulesChecker::CREATE));
        $this->assertEquals(['worst thing ever'], $entity->getError('name'));
    }

    public function testNamedArgumentsOverrideOptionsInRuleAndMessage(): void
    {
        $entity = new Entity(['name' => 'larry']);
        $rules = new RulesChecker();
        $rules->addCreate(
            function (Entity $entity, array $scope): bool {
                $this->assertSame('name', $scope['errorField']);
                $this->assertSame('custom', $scope['extra']);

                return false;
            },
            'blocked',
            ['errorField' => 'other', 'message' => 'Original', 'extra' => 'custom'],
            errorField: 'name',
            message: fn(Entity $entity, array $scope): string => $entity->name . ' ' . $scope['reason'],
        );

        $this->assertFalse($rules->checkCreate($entity, ['reason' => 'is blocked']));
        $this->assertSame(['blocked' => 'larry is blocked'], $entity->getError('name'));
    }

    public function testNamedArgumentWithShorthandOptions(): void
    {
        $rules = new RulesChecker();
        $rules->addDelete(
            fn(): bool => false,
            ['errorField' => 'name', 'message' => 'Original'],
            ['errorField' => 'ignored'],
            message: 'Cannot delete',
        );
        $entity = new Entity();

        $this->assertFalse($rules->checkDelete($entity));
        $this->assertSame(['Cannot delete'], $entity->getError('name'));
    }

    public function testShorthandOptionsReachAddErrorOverride(): void
    {
        $rules = new class extends RulesChecker {
            protected function addError(callable $rule, array|string|null $name = null, array $options = []): RuleInvoker
            {
                if (is_array($name)) {
                    $name['errorField'] = 'custom';
                }

                return parent::addError($rule, $name, $options);
            }
        };
        $rules->add(fn(): bool => false, ['message' => 'Original'], message: 'Override');
        $entity = new Entity();

        $this->assertFalse($rules->checkCreate($entity));
        $this->assertSame(['Override'], $entity->getError('custom'));
    }

    public function testLegacyMessageIsPassedToRuleBeforeResolvingErrors(): void
    {
        $rules = new RulesChecker();
        $rules->add(fn(Entity $entity, array $scope): bool => $scope['message'] === false, ['message' => false]);

        $this->assertTrue($rules->checkCreate(new Entity()));
    }

    public function testAddWithArrayOptions(): void
    {
        $entity = new Entity([
            'name' => 'larry',
        ]);

        $rules = new RulesChecker();
        $rules->add(
            fn(): bool => false,
            ['message' => 'this is bad', 'errorField' => 'name'],
        );

        $this->assertFalse($rules->check($entity, RulesChecker::CREATE));
        $this->assertEquals(['this is bad'], $entity->getError('name'));
    }

    /**
     * Test that returned error messages work.
     */
    public function testAddWithoutFields(): void
    {
        $entity = new Entity([
            'name' => 'larry',
        ]);

        $rules = new RulesChecker();
        $rules->add(fn(): bool => false);

        $this->assertFalse($rules->check($entity, RulesChecker::CREATE));
        // When no errorField is specified, errors are set on '_rule' field
        $this->assertEquals(['_rule' => ['invalid']], $entity->getErrors());
    }

    public function testRemove(): void
    {
        $entity = new Entity([
            'name' => 'larry',
        ]);

        $rules = new RulesChecker();
        $rules->add(
            fn(): bool => false,
            'ruleName',
        );

        $this->assertFalse($rules->check($entity, RulesChecker::CREATE));

        $rules->remove('ruleName');
        $this->assertTrue($rules->check($entity, RulesChecker::CREATE));
    }

    public function testRemoveCreate(): void
    {
        $rules = new RulesChecker();
        $rules->addCreate(
            fn(): bool => false,
            'ruleName',
        );

        $entity = new Entity();
        $this->assertFalse($rules->check($entity, RulesChecker::CREATE));

        $rules->removeCreate('ruleName');
        $this->assertTrue($rules->check($entity, RulesChecker::CREATE));
    }

    public function testRemoveUpdate(): void
    {
        $rules = new RulesChecker();
        $rules->addUpdate(
            fn(): bool => false,
            'ruleName',
        );

        $entity = new Entity();
        $this->assertFalse($rules->check($entity, RulesChecker::UPDATE));

        $rules->removeUpdate('ruleName');
        $this->assertTrue($rules->check($entity, RulesChecker::UPDATE));
    }

    public function testRemoveDelete(): void
    {
        $rules = new RulesChecker();
        $rules->addDelete(
            fn(): bool => false,
            'ruleName',
        );

        $entity = new Entity();
        $this->assertFalse($rules->check($entity, RulesChecker::DELETE));

        $rules->removeDelete('ruleName');
        $this->assertTrue($rules->check($entity, RulesChecker::DELETE));
    }

    public function testAddDuplicateName(): void
    {
        $rules = new RulesChecker();
        $rules->add(fn(): bool => false, 'myUniqueName');

        $this->expectException(CakeException::class);
        $rules->add(fn(): bool => true, 'myUniqueName');
        $this->fail('Exception not thrown');
    }

    public function testAddCreateDuplicateName(): void
    {
        $rules = new RulesChecker();
        $rules->addCreate(fn(): bool => false, 'myUniqueName');

        $this->expectException(CakeException::class);
        $rules->addCreate(fn(): bool => true, 'myUniqueName');
        $this->fail('Exception not thrown');
    }

    public function testAddUpdateDuplicateName(): void
    {
        $rules = new RulesChecker();
        $rules->addUpdate(fn(): bool => false, 'myUniqueName');

        $this->expectException(CakeException::class);
        $rules->addUpdate(fn(): bool => true, 'myUniqueName');
        $this->fail('Exception not thrown');
    }

    public function testAddDeleteDuplicateName(): void
    {
        $rules = new RulesChecker();
        $rules->addDelete(fn(): bool => false, 'myUniqueName');

        $this->expectException(CakeException::class);
        $rules->addDelete(fn(): bool => true, 'myUniqueName');
        $this->fail('Exception not thrown');
    }
}
