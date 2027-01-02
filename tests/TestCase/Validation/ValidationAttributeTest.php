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
namespace Cake\Test\TestCase\Validation;

use Attribute;
use Cake\Core\Exception\CakeException;
use Cake\Database\Schema\TableSchema;
use Cake\Form\Form;
use Cake\ORM\Table;
use Cake\TestSuite\TestCase;
use Cake\Validation\Attribute\AllowEmptyArray;
use Cake\Validation\Attribute\Email;
use Cake\Validation\Attribute\Inherit;
use Cake\Validation\Attribute\Integer;
use Cake\Validation\Attribute\MaxLength;
use Cake\Validation\Attribute\Nested;
use Cake\Validation\Attribute\NestedMany;
use Cake\Validation\Attribute\RequirePresence;
use Cake\Validation\Attribute\Rule;
use Cake\Validation\Enum\When;
use Cake\Validation\Validation;
use Cake\Validation\ValidationRule;
use Cake\Validation\Validator;
use Cake\View\Form\FormContext;
use Closure;
use InvalidArgumentException;
use Mockery;
use Override;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionClass;
use ReflectionFunction;
use ReflectionMethod;
use ReflectionParameter;
use RuntimeException;
use TestApp\Model\Entity\ValidationAttributeChild;
use TestApp\Model\Entity\ValidationAttributeEntity;
use TestApp\Validation\ReferenceRule;
use TypeError;

/**
 * Verifies the attribute catalog and its integration with form and ORM validation.
 */
class ValidationAttributeTest extends TestCase
{
    /**
     * Discover the fluent and provider rules that have dedicated attributes.
     *
     * @return iterable<string, array{class-string<\Cake\Validation\Attribute\ValidationAttributeInterface>, \ReflectionMethod}>
     */
    public static function builtInRules(): iterable
    {
        $fluent = [];
        foreach (new ReflectionClass(Validator::class)->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
            $parameters = $method->getParameters();
            if (
                ($parameters[0]->name ?? null) !== 'field'
                || (string)$method->getReturnType() !== 'static'
                || in_array($method->name, ['add', 'addNested', 'addNestedMany', 'remove'], true)
            ) {
                continue;
            }

            $fluent[strtolower($method->name)] = true;
            $name = $method->name === 'array' ? 'IsArray' : ucfirst($method->name);
            yield $method->name => ['Cake\Validation\Attribute\\' . $name, $method];
        }

        foreach (new ReflectionClass(Validation::class)->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
            if (
                isset($fluent[strtolower($method->name)])
                || in_array($method->name, ['isArray', 'isInteger', 'isScalar'], true)
            ) {
                continue;
            }

            yield $method->name => ['Cake\Validation\Attribute\\' . ucfirst($method->name), $method];
        }
    }

    /**
     * Check that every built-in rule has an attribute and forwards each option.
     *
     * @param class-string<\Cake\Validation\Attribute\ValidationAttributeInterface> $class The attribute class.
     * @param \ReflectionMethod $method The existing validation API.
     */
    #[DataProvider('builtInRules')]
    public function testBuiltInRuleForwardsOptions(string $class, ReflectionMethod $method): void
    {
        $reflection = new ReflectionClass($class);
        $target = $reflection->getAttributes(Attribute::class)[0]->newInstance();
        $this->assertSame(Attribute::TARGET_PROPERTY, $target->flags);

        $parameters = array_slice($method->getParameters(), 1);
        $isPresence = $method->name === 'requirePresence';
        if ($isPresence) {
            array_pop($parameters);
        }
        $isProvider = $method->isStatic();
        if ($isProvider) {
            $parameters = array_values(array_filter(
                $parameters,
                static fn(ReflectionParameter $parameter): bool => $parameter->name !== 'context',
            ));
        }
        $constructorParameters = $reflection->getConstructor()?->getParameters() ?? [];
        $this->assertCount(count($parameters) + ($isProvider ? 2 : 0), $constructorParameters);
        foreach ($parameters as $index => $parameter) {
            $attributeParameter = $constructorParameters[$index];
            $this->assertSame($parameter->name, $attributeParameter->name);
            $type = (string)$parameter->getType();
            if ($isPresence && $parameter->name === 'when') {
                $type = str_replace('|null', '', $type);
            }
            $this->assertSame($type, (string)$attributeParameter->getType());
            $this->assertSame($parameter->isDefaultValueAvailable(), $attributeParameter->isDefaultValueAvailable());
            if ($parameter->isDefaultValueAvailable()) {
                $default = $isPresence && $parameter->name === 'when' ? true : $parameter->getDefaultValue();
                $this->assertSame($default, $attributeParameter->getDefaultValue());
            }
        }

        $arguments = array_map(
            static fn(ReflectionParameter $parameter): mixed => match ((string)$parameter->getType()) {
                When::class . '|Closure|bool',
                When::class . '|Closure|bool|null',
                When::class . '|Closure|null' => When::Update,
                'bool' => !$parameter->getDefaultValue(),
                'int', '?int', 'int|float', 'string|int' => 17,
                'array', 'array|string' => ['example'],
                default => 'example-' . $parameter->name,
            },
            $parameters,
        );
        if (!$isProvider) {
            $validator = Mockery::mock(Validator::class);
            $validator->shouldReceive($method->name)->once()->with('value', ...$arguments)->andReturnSelf();
            $reflection->newInstance(...$arguments)->apply($validator, 'value');

            return;
        }

        $attribute = $reflection->newInstance(...[...$arguments, 'Provider error', When::Update]);
        $validator = new Validator();
        $attribute->apply($validator, 'value');
        $rule = $validator->field('value')->rule($method->name);
        $this->assertNotNull($rule);
        $this->assertSame($method->name, new ReflectionFunction($rule->callable)->getName());
        $this->assertSame($arguments, $rule->pass);
        $this->assertSame('Provider error', $rule->message);
        $this->assertSame(When::Update, $rule->on);
    }

    /**
     * Import inherited and private attributes, favoring the most-derived property.
     */
    public function testAddFromSelectsInstanceProperties(): void
    {
        $source = new class extends ValidationAttributeEntity {
            #[MaxLength(2, message: 'Enter two characters at most')]
            public protected(set) string $email;

            #[Integer]
            public static int $ignored;

            #[ReferenceRule]
            public string $hooked {
                get => throw new RuntimeException('Reading the property would invoke its hook');
            }
        };
        $validator = new Validator();
        $this->assertSame($validator, $validator->addFrom($source::class, fields: []));
        $this->assertCount(0, $validator);

        $validator->addFrom($source::class, fields: ['hooked', 'reference', 'email', 'email']);
        $this->assertFalse($validator->hasField('quantity'));
        $this->assertFalse($validator->hasField('ignored'));
        $this->assertSame([], $validator->validate(['email' => 'ab', 'reference' => 'ok', 'hooked' => 'ref-1']));
        $this->assertSame(
            [
                'email' => ['maxLength' => 'Enter two characters at most'],
                'hooked' => ['regex' => 'Enter a reference with a ref- prefix'],
                'reference' => ['notBlank' => 'Enter a reference'],
            ],
            $validator->validate(['email' => 'too long', 'hooked' => 'bad', 'reference' => '   ']),
        );
    }

    /**
     * A redeclared property without attributes supplies no validation rules.
     */
    public function testAddFromUsesRedeclaredPropertyWithoutAttributes(): void
    {
        $source = new class extends ValidationAttributeEntity {
            public protected(set) string $email;
        };

        $validator = new Validator()->addFrom($source::class, fields: ['email']);

        $this->assertFalse($validator->hasField('email'));
    }

    /**
     * Only marked properties extend their parent's rules, with parent rules applied first.
     */
    public function testAddFromInheritsPerProperty(): void
    {
        $validator = new Validator()->addFrom(ValidationAttributeChild::class);

        $this->assertSame(
            [
                'email' => [
                    'email' => 'Enter an email address',
                    'minLength' => 'Enter at least eight characters',
                ],
            ],
            $validator->validate(['email' => 'bad', 'quantity' => 'invalid']),
        );
    }

    /**
     * Follow each chain only as far as the first declaration without Inherit.
     */
    public function testAddFromInheritsAcrossMultipleDeclarations(): void
    {
        $source = new class extends ValidationAttributeChild {
            #[Inherit]
            #[RequirePresence(false)]
            public protected(set) string $email;

            #[Inherit]
            public protected(set) int $quantity;
        };
        $validator = new Validator()->addFrom($source::class, fields: ['email', 'quantity']);

        $this->assertSame([], $validator->validate(['quantity' => 'invalid']));
        $errors = $validator->validate(['email' => 'bad']);
        $this->assertSame(['email', 'minLength'], array_keys($errors['email']));
        $this->assertArrayHasKey('_required', $errors['quantity']);
    }

    /**
     * Inheriting a rule with the same name preserves the validator's duplicate rule error.
     */
    public function testAddFromRejectsDuplicateInheritedRule(): void
    {
        $source = new class extends ValidationAttributeEntity {
            #[Inherit]
            #[MaxLength(50)]
            public protected(set) string $email;
        };

        $this->expectException(CakeException::class);
        $this->expectExceptionMessage('maxLength');
        new Validator()->addFrom($source::class);
    }

    /**
     * Reject a misspelled field before importing any rules.
     */
    public function testAddFromRejectsUnknownField(): void
    {
        $validator = new Validator();
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('::$quanity');
        try {
            $validator->addFrom(ValidationAttributeEntity::class, fields: ['email', 'quanity']);
        } finally {
            $this->assertFalse($validator->hasField('email'));
        }
    }

    /**
     * Preserve the validator's duplicate-rule errors across fluent rules and attributes.
     */
    public function testAddFromRetainsDuplicateRuleBehavior(): void
    {
        $this->expectException(CakeException::class);
        $validator = new Validator()->email('email');
        $validator->addFrom(ValidationAttributeEntity::class, fields: ['email']);
    }

    /**
     * Preserve callbacks, conditions, provider options and repeatable rule declarations.
     */
    public function testRuleAttributesUseNativeOptions(): void
    {
        $source = new class {
            #[Rule(
                'available',
                rule: static function (string $value, array $context): bool {
                    return $value === ($context['data']['reference'] ?? null);
                },
                when: static function (array $context): bool {
                    return $context['newRecord'];
                },
                message: 'The references differ',
                last: true,
            )]
            #[Rule(
                'prefix',
                rule: 'hasPrefix',
                when: When::Update,
                message: 'Enter an ID',
                provider: 'references',
                pass: ['id-'],
            )]
            public string $code;

            #[MaxLength(2, message: 'Too long', when: self::isUpdate(...))]
            public string $label;

            /**
             * Limit validation to updates.
             */
            public static function isUpdate(array $context): bool
            {
                return !$context['newRecord'];
            }
        };
        $provider = new class {
            /**
             * Check a string begins with the requested prefix.
             */
            public function hasPrefix(string $value, string $prefix): bool
            {
                return str_starts_with($value, $prefix);
            }
        };
        $validator = new Validator()->setProvider('references', $provider)->addFrom($source::class);

        $this->assertSame(
            ['code' => ['available' => 'The references differ']],
            $validator->validate(['code' => 'bad', 'reference' => 'id-valid', 'label' => 'long']),
        );
        $this->assertSame(
            ['code' => ['prefix' => 'Enter an ID'], 'label' => ['maxLength' => 'Too long']],
            $validator->validate(['code' => 'bad', 'label' => 'long'], false),
        );
        $this->assertSame([], $validator->validate(['code' => 'id-valid', 'reference' => 'id-valid']));
    }

    /**
     * Rules accept a configured rule or a method with arguments and inherit validator defaults.
     */
    public function testRuleReferencesAndDefaults(): void
    {
        $configured = new ValidationRule(static fn(): bool => true);
        $validator = new Validator()->setStopOnFailure();

        new Rule('configured', rule: $configured)->apply($validator, 'value');
        new Rule('email')->apply($validator, 'email');
        new Rule('length', rule: ['minLength', 3], last: false)->apply($validator, 'value');

        $this->assertSame($configured, $validator->field('value')->rule('configured'));
        $this->assertTrue($validator->field('email')->rule('email')?->last);
        $this->assertFalse($validator->field('value')->rule('length')?->last);
        $this->assertArrayHasKey('length', $validator->validate(['value' => 'ab'])['value']);
    }

    /**
     * A prebuilt rule owns its configuration.
     */
    public function testRuleRejectsOptionsForConfiguredRule(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new Rule('configured', rule: new ValidationRule(static fn(): bool => true), last: false);
    }

    /**
     * Timing enums control required fields and empty values independently.
     */
    public function testPresenceAndEmptyAttributesUseLifecycleConditions(): void
    {
        $source = new class {
            #[RequirePresence(when: When::Create, message: 'Enter tags')]
            #[AllowEmptyArray(message: 'Enter at least one tag', when: When::Update)]
            public array $tags;
        };
        $validator = new Validator()->addFrom($source::class);

        $this->assertSame(['tags' => ['_required' => 'Enter tags']], $validator->validate([]));
        $this->assertSame(['tags' => ['_empty' => 'Enter at least one tag']], $validator->validate(['tags' => []]));
        $this->assertSame([], $validator->validate([], false));
        $this->assertSame([], $validator->validate(['tags' => []], false));
    }

    /**
     * Reject a string timing value declared in a strict file.
     */
    public function testTimingAttributesRejectStrings(): void
    {
        $source = new class {
            #[AllowEmptyArray(when: 'udpate')]
            public array $tags;
        };

        $this->expectException(TypeError::class);
        new Validator()->addFrom($source::class);
    }

    /**
     * Lazy child validators support recursive arrays and use their parent's providers.
     */
    public function testNestedAttributesValidateClassAndValidatorSources(): void
    {
        $source = new class {
            #[Rule('matches', message: 'Invalid label', provider: 'custom')]
            public string $label;

            #[Nested(self::class)]
            public array $child;

            #[NestedMany(self::class, message: 'Invalid children', when: When::Create)]
            public array $children;
        };
        $provider = new class {
            /**
             * Only allow the configured label.
             */
            public function matches(string $label): bool
            {
                return $label === 'valid';
            }
        };
        $validator = new Validator()->setProvider('custom', $provider)->addFrom($source::class);
        $configured = new Validator()->requirePresence('postal_code', message: 'Enter a postal code');
        new Nested($configured)->apply($validator, 'address');

        $this->assertSame(
            [
                'child' => ['child' => ['label' => ['matches' => 'Invalid label']]],
                'children' => [
                    1 => ['label' => ['matches' => 'Invalid label']],
                    Validator::NESTED => 'Invalid children',
                ],
                'address' => ['postal_code' => ['_required' => 'Enter a postal code']],
            ],
            $validator->validate([
                'label' => 'valid',
                'child' => ['child' => ['label' => 'broken']],
                'children' => [['label' => 'valid'], ['label' => 'broken']],
                'address' => [],
            ]),
        );
        $this->assertSame([], $validator->validate(['children' => [['label' => 'broken']]], false));
    }

    /**
     * Nested attributes use the parent's factory to build validators with independent field rules.
     */
    public function testNestedAttributesUseParentValidatorFactory(): void
    {
        $source = new class {
            /**
             * Address validated with the application's fallback message.
             */
            #[Email]
            public string $email;

            /**
             * Address with a field-specific message.
             */
            #[Email(message: 'Enter a backup email address')]
            public string $backup_email;

            /**
             * Contact submitted as a nested record.
             */
            #[Nested(self::class)]
            public array $contact;

            /**
             * Contacts submitted as a list of nested records.
             */
            #[NestedMany(self::class)]
            public array $contacts;
        };
        $validator = new class ('Enter a work email address') extends Validator {
            /**
             * Set the application's default email validation message.
             */
            public function __construct(private readonly string $emailMessage)
            {
                parent::__construct();
            }

            /**
             * Apply the configured fallback when the email rule has no explicit message.
             */
            #[Override]
            public function email(
                string $field,
                bool $checkMX = false,
                ?string $message = null,
                When|Closure|null $when = null,
            ): static {
                return parent::email($field, $checkMX, $message ?? $this->emailMessage, $when);
            }

            /**
             * Pass the application's message to a fresh child validator.
             */
            #[Override]
            protected function createNestedValidator(): Validator
            {
                return new self($this->emailMessage);
            }
        };
        $validator->addFrom($source::class)->requirePresence('registration_id');

        $contact = ['email' => 'invalid', 'backup_email' => 'invalid'];
        $contactErrors = [
            'email' => ['email' => 'Enter a work email address'],
            'backup_email' => ['email' => 'Enter a backup email address'],
        ];
        $this->assertSame(
            ['contact' => $contactErrors, 'contacts' => [$contactErrors]],
            $validator->validate([
                'registration_id' => '123',
                'contact' => $contact,
                'contacts' => [$contact],
            ]),
        );
    }

    /**
     * Attributes drive form errors and rendering through the selected validator.
     */
    public function testModellessFormUsesImportedRules(): void
    {
        $form = new class extends Form {
            /**
             * Use only the shared email rules for this form.
             */
            public function validationInvite(Validator $validator): Validator
            {
                return $validator->addFrom(ValidationAttributeEntity::class, fields: ['email']);
            }
        };
        $context = new FormContext(['entity' => $form, 'validator' => 'invite']);

        $this->assertFalse($form->execute([], ['validate' => 'invite']));
        $this->assertArrayHasKey('_required', $form->getError('email'));
        $this->assertFalse($form->execute(['email' => ''], ['validate' => 'invite']));
        $this->assertArrayHasKey('_empty', $context->error('email'));
        $this->assertFalse($form->execute(['email' => 'invalid'], ['validate' => 'invite']));
        $this->assertSame(['email' => 'Enter an email address'], $context->error('email'));
        $this->assertSame('invalid', $context->val('email'));
        $this->assertTrue($context->isRequired('email'));
        $this->assertSame(100, $context->getMaxLength('email'));
        $this->assertTrue($form->execute(['email' => 'invite@example.org', 'quantity' => 'invalid'], ['validate' => 'invite']));
    }

    /**
     * Reject invalid raw input before the ORM populates a typed property.
     */
    public function testTableValidatesInputBeforeMarshallingTypedProperty(): void
    {
        $table = new class (['alias' => 'AttributeRecords', 'entityClass' => ValidationAttributeEntity::class]) extends Table {
            /**
             * Import the rules relevant to table submissions.
             */
            public function validationDefault(Validator $validator): Validator
            {
                return $validator->addFrom($this->getEntityClass(), fields: ['quantity']);
            }
        };
        $table->setSchema(new TableSchema('attribute_records', ['quantity' => ['type' => 'integer']]));
        $invalid = $table->newEntity(['quantity' => 'invalid']);
        $this->assertSame(['integer' => 'Enter an integer'], $invalid->getError('quantity'));
        $this->assertFalse($invalid->has('quantity'));
        $this->assertSame('invalid', $invalid->getInvalidField('quantity'));

        $valid = $table->newEntity(['quantity' => '12']);
        $this->assertSame([], $valid->getErrors());
        $this->assertSame(12, $valid->get('quantity'));
    }
}
