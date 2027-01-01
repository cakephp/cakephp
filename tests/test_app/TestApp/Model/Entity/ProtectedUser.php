<?php
declare(strict_types=1);

namespace TestApp\Model\Entity;

use Cake\Datasource\Attribute\Guarded;
use Cake\Datasource\Attribute\Hidden;
use Cake\ORM\Entity;

/**
 * Entity for testing with hidden fields.
 */
class ProtectedUser extends Entity
{
    protected array $hidden = ['password'];

    #[Guarded]
    #[Hidden]
    private string $internalCode;
}
