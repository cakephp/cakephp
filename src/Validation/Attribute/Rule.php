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
namespace Cake\Validation\Attribute;

use Attribute;
use Cake\Validation\Enum\When;
use Cake\Validation\ValidationRule;
use Cake\Validation\Validator;
use Closure;
use InvalidArgumentException;

/**
 * Adds a named rule using the same options as {@see Validator::add()}.
 */
#[Attribute(Attribute::TARGET_PROPERTY | Attribute::IS_REPEATABLE)]
final readonly class Rule implements ValidationAttributeInterface
{
    /**
     * The configured rule to register with the validator.
     *
     * @var \Cake\Validation\ValidationRule|array<string, mixed>
     */
    private ValidationRule|array $rule;

    /**
     * Set the name and configuration of the rule.
     *
     * @param string $name The name of the rule.
     * @param \Cake\Validation\ValidationRule|callable|list<mixed>|string|null $rule The implementation of the rule.
     *   Defaults to the named provider method matching the rule name.
     * @param \Cake\Validation\Enum\When|\Closure(array<string, mixed>): bool|null $when When the rule applies.
     * @param string|null $message The error message when the rule fails.
     * @param string $provider The name of the rule provider.
     * @param array $pass Additional arguments for the rule.
     * @param bool|null $last Whether to stop after failure, or null to use the validator's setting.
     */
    public function __construct(
        private string $name,
        callable|ValidationRule|array|string|null $rule = null,
        When|Closure|null $when = null,
        ?string $message = null,
        string $provider = 'default',
        array $pass = [],
        ?bool $last = null,
    ) {
        if ($rule instanceof ValidationRule) {
            if ($when !== null || $message !== null || $provider !== 'default' || $pass !== [] || $last !== null) {
                throw new InvalidArgumentException('A configured ValidationRule cannot be combined with rule options.');
            }
            $this->rule = $rule;

            return;
        }

        $options = [
            'rule' => is_object($rule) ? $rule(...) : ($rule ?? $name),
            'on' => $when,
            'message' => $message,
            'provider' => $provider,
            'pass' => $pass,
        ];
        if ($last !== null) {
            $options['last'] = $last;
        }

        $this->rule = $options;
    }

    /**
     * Add the configured rule to the selected field.
     */
    public function apply(Validator $validator, string $field): void
    {
        $validator->add($field, $this->name, $this->rule);
    }
}
