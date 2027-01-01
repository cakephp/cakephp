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
namespace Cake\ORM\Attribute\Marshal;

use Attribute;
use Closure;
use ReflectionFunction;

/**
 * Apply a custom string normalizer in declaration order during marshalling.
 *
 * A second parameter named $context receives the submitted data after beforeMarshal,
 * the current field name and the newRecord flag.
 *
 * Example: #[Using(Reference::normalize(...))]
 *
 * @phpstan-type Context array{data: array<string, mixed>, field: string, newRecord: bool}
 */
#[Attribute(Attribute::TARGET_PROPERTY | Attribute::IS_REPEATABLE)]
readonly class Using implements NormalizerInterface
{
    /**
     * @var (\Closure(string): string)|(\Closure(string, Context): string)
     */
    private Closure $normalizer;

    /**
     * @param (callable(string): string)|(callable(string, Context): string) $normalizer The callback to apply.
     */
    public function __construct(callable $normalizer)
    {
        $this->normalizer = $normalizer(...);
    }

    /**
     * @inheritDoc
     */
    public function normalize(string $value, array $context = []): string
    {
        $args = [$value];
        $parameters = new ReflectionFunction($this->normalizer)->getParameters();
        if ($context !== [] && isset($parameters[1]) && $parameters[1]->getName() === 'context') {
            $args[] = $context;
        }

        return ($this->normalizer)(...$args);
    }
}
