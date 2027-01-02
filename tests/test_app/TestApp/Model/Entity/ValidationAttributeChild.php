<?php
declare(strict_types=1);

namespace TestApp\Model\Entity;

use Cake\Validation\Attribute\Inherit;
use Cake\Validation\Attribute\MinLength;
use Cake\Validation\Attribute\RequirePresence;

/**
 * Extend the email rules but replace the quantity rules.
 */
class ValidationAttributeChild extends ValidationAttributeEntity
{
    #[Inherit]
    #[MinLength(8, message: 'Enter at least eight characters')]
    public protected(set) string $email;

    #[RequirePresence]
    public protected(set) int $quantity;
}
