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
     * @param \Cake\Container\ServiceProvider\ServiceProviderInterface $provider
     * @return $this
     */
    public function add(ServiceProviderInterface $provider): self;

    /**
     * @param string $id
     */
    public function provides(string $id): bool;

    /**
     * @param string $service
     */
    public function register(string $service): void;
}
