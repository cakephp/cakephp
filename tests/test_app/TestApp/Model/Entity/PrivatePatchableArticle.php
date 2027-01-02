<?php
declare(strict_types=1);

namespace TestApp\Model\Entity;

use Cake\Datasource\Attribute\Patchable;
use Cake\ORM\Entity;

class PrivatePatchableArticle extends Entity
{
    #[Patchable]
    private string $title;
}
