<?php
declare(strict_types=1);

namespace Cake\Container\ServiceProvider;

use Cake\Container\ContainerAwareInterface;
use IteratorAggregate;

/**
 * @template-extends \IteratorAggregate<\Cake\Container\ServiceProvider\ServiceProviderInterface>
 */
interface ServiceProviderAggregateInterface extends ContainerAwareInterface, IteratorAggregate
{
    /**
     * @return $this
     */
    public function add(ServiceProviderInterface $provider): self;

    public function provides(string $id): bool;

    public function register(string $service): void;

    /**
     * Register the services of every provider that has not been used yet.
     */
    public function registerAll(): void;
}
