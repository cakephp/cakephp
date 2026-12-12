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
namespace Cake\Datasource\Attribute;

use Attribute;

/**
 * Exclude an entity property from guarded mass assignment.
 *
 * Explicit patchable map entries take precedence over this attribute. A Guarded
 * declaration takes precedence over Patchable on the same field.
 */
#[Attribute(Attribute::TARGET_PROPERTY)]
final readonly class Guarded
{
}
