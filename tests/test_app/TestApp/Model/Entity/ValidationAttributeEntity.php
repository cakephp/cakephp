<?php
declare(strict_types=1);

namespace TestApp\Model\Entity;

use Cake\ORM\Entity;
use Cake\Validation\Attribute\Email;
use Cake\Validation\Attribute\Integer;
use Cake\Validation\Attribute\MaxLength;
use Cake\Validation\Attribute\NotBlank;
use Cake\Validation\Attribute\NotEmptyString;
use Cake\Validation\Attribute\RequirePresence;

/**
 * An entity with validation rules shared by a form and a table.
 */
class ValidationAttributeEntity extends Entity
{
    #[RequirePresence]
    #[NotEmptyString]
    #[Email(message: 'Enter an email address')]
    #[MaxLength(100)]
    public protected(set) string $email;

    #[Integer(message: 'Enter an integer')]
    public protected(set) int $quantity;

    #[NotBlank(message: 'Enter a reference')]
    private string $reference;
}
