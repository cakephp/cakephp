<?php
declare(strict_types=1);

namespace TestApp\Model\Entity;

use Cake\Datasource\Attribute\Guarded;
use Cake\Datasource\Attribute\Patchable;
use Cake\ORM\Attribute\Marshal\Trim;
use Cake\ORM\Attribute\Marshal\Ucfirst;
use Cake\ORM\Attribute\Marshal\Uppercase;
use Cake\ORM\Attribute\Marshal\Using;
use Cake\ORM\Entity;

/**
 * Article with input normalization and mass assignment attributes.
 */
class MarshalledArticle extends Entity
{
    #[Patchable]
    #[Trim]
    #[Ucfirst]
    public protected(set) string $title;

    #[Guarded]
    #[Uppercase]
    public protected(set) ?string $body;

    #[Patchable]
    #[Using(trim(...))]
    #[Using(self::stripPrefix(...))]
    public protected(set) string $reference;

    /**
     * Remove a single prefix so a second invocation would change the result.
     */
    public static function stripPrefix(string $value): string
    {
        return str_starts_with($value, 'REF-') ? substr($value, 4) : $value;
    }
}
