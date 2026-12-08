<?php
declare(strict_types=1);

namespace Cake\Container\ServiceProvider;

use Cake\Container\ContainerAwareInterface;

interface ServiceProviderInterface extends ContainerAwareInterface
{
    /**
     * @return string
     */
    public function getIdentifier(): string;

    /**
     * @return bool
     */
    public function provides(string $id): bool;

    /**
     * @return void
     */
    public function register(): void;

    /**
     * @return $this
     */
    public function setIdentifier(string $id): ServiceProviderInterface;
}
