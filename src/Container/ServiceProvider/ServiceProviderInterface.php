<?php
declare(strict_types=1);

namespace Cake\Container\ServiceProvider;

use Cake\Container\ContainerAwareInterface;

interface ServiceProviderInterface extends ContainerAwareInterface
{
    public function getIdentifier(): string;

    public function provides(string $id): bool;

    public function register(): void;

    /**
     * @return $this
     */
    public function setIdentifier(string $id): self;
}
