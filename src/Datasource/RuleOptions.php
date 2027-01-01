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

use Closure;

/**
 * Error settings for an application rule and the original options passed to callbacks.
 *
 * @internal
 */
class RuleOptions
{
    /**
     * @param array<string, mixed> $scope Preserve custom keys and explicitly supplied nulls for callbacks.
     */
    public function __construct(public readonly array $scope)
    {
    }

    /**
     * Resolve error settings only when a rule fails. Legacy callbacks may use
     * the same keys for their own purposes.
     */
    public function errorField(?string $name): string
    {
        return $this->scope['errorField'] ?? $name ?? '_rule';
    }

    /**
     * @param array<string, mixed> $scope The combined rule and runtime options.
     * @return array<string|int, mixed>
     */
    public function errors(?string $name, ?string $message, EntityInterface $entity, array $scope): array
    {
        $message ??= $this->scope['message'] ?? 'invalid';
        if ($message instanceof Closure) {
            $message = $message($entity, $scope);
        }

        return $name ? [$name => $message] : [$message];
    }
}
