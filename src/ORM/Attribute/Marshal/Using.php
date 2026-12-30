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

/**
 * Apply a custom string normalizer in declaration order during marshalling.
 *
 * Example: #[Using(Reference::normalize(...))]
 */
#[Attribute(Attribute::TARGET_PROPERTY | Attribute::IS_REPEATABLE)]
readonly class Using implements NormalizerInterface
{
    /**
     * @var \Closure(string): string
     */
    private Closure $normalizer;

    /**
     * @param callable(string): string $normalizer Receives the submitted string.
     */
    public function __construct(callable $normalizer)
    {
        $this->normalizer = $normalizer(...);
    }

    /**
     * @inheritDoc
     */
    public function normalize(string $value): string
    {
        return ($this->normalizer)($value);
    }
}
