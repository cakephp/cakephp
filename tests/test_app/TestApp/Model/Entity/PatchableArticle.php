<?php
declare(strict_types=1);

namespace TestApp\Model\Entity;

use Cake\Datasource\Attribute\Guarded;
use Cake\Datasource\Attribute\Hidden;
use Cake\Datasource\Attribute\Patchable;
use Cake\ORM\Entity;

/**
 * Article with patchability declared using attributes.
 */
class PatchableArticle extends Entity
{
    #[Guarded]
    public protected(set) int $id;

    #[Patchable]
    public protected(set) string $title;

    #[Hidden]
    public protected(set) string $internalNote;
}
