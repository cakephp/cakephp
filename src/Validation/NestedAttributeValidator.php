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
namespace Cake\Validation;

/**
 * Loads validation attributes when nested data is first validated.
 *
 * @internal
 */
final class NestedAttributeValidator extends Validator
{
    /**
     * The validator built from the nested class's attributes.
     *
     * @var \Cake\Validation\Validator|null
     */
    private ?Validator $validator = null;

    /**
     * Store the attribute source and the validator supplying its providers.
     *
     * @param class-string $class The class containing the attributes.
     * @param \Cake\Validation\Validator $parent The enclosing validator.
     */
    public function __construct(private string $class, private Validator $parent)
    {
        parent::__construct();
    }

    /**
     * Build the child validator on demand so recursive declarations follow the data.
     */
    public function validate(array $data, bool $newRecord = true, array $context = []): array
    {
        if ($this->validator === null) {
            $validator = new Validator();
            foreach ($this->parent->providers() as $name) {
                $provider = $this->parent->getProvider($name);
                if ($provider !== null) {
                    $validator->setProvider($name, $provider);
                }
            }

            $this->validator = $validator->addFrom($this->class);
        }

        return $this->validator->validate($data, $newRecord, $context);
    }
}
