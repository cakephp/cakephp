<?php
declare(strict_types=1);

namespace TestApp\Model\Entity;

use Cake\Datasource\Attribute\Virtual;
use Cake\ORM\Entity;

class VirtualUser extends Entity
{
    protected array $virtual = [
        'bonus',
    ];

    #[Virtual]
    public string $greeting {
        get => 'Hello';
    }

    protected function _getBonus(): string
    {
        return 'bonus';
    }
}
