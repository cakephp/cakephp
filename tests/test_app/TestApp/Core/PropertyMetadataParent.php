<?php
declare(strict_types=1);

namespace TestApp\Core;

/**
 * Provides inherited property declarations for the metadata factory tests.
 */
class PropertyMetadataParent
{
    /**
     * A property available for a subclass to redeclare.
     */
    protected string $title;

    /**
     * A private declaration retained in metadata for subclasses.
     */
    private string $reference = 'parent';

    /**
     * A static property excluded from instance metadata.
     */
    public static string $shared;

    /**
     * Return the reference stored by the parent.
     */
    public function getReference(): string
    {
        return $this->reference;
    }
}
