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
namespace Cake\ORM\Association;

use Cake\ORM\Enum\SaveStrategy;

/**
 * Save strategy shared by hasMany and belongsToMany associations.
 *
 * @internal
 */
trait SaveStrategyTrait
{
    /**
     * Sets the strategy used to save associated records.
     *
     * @return $this
     */
    public function setSaveStrategy(SaveStrategy $strategy): static
    {
        $this->saveStrategy = $strategy;

        return $this;
    }

    /**
     * Gets the strategy used to save associated records.
     */
    public function getSaveStrategy(): SaveStrategy
    {
        return $this->saveStrategy;
    }
}
