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

/**
 * Strip whitespace from both ends of a submitted string.
 */
#[Attribute(Attribute::TARGET_PROPERTY)]
readonly class Trim implements NormalizerInterface
{
    /**
     * @inheritDoc
     */
    public function normalize(string $value, array $context = []): string
    {
        return trim($value);
    }
}
