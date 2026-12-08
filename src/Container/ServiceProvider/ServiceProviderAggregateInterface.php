<?php
declare(strict_types=1);

namespace Cake\Container\ServiceProvider;

use Cake\Container\ContainerAwareInterface;
use IteratorAggregate;

/**
 * @template-extends \IteratorAggregate<string, \Cake\Container\ServiceProvider\ServiceProviderInterface>
 */
interface ServiceProviderAggregateInterface extends ContainerAwareInterface, IteratorAggregate
{
    /**
     * @return $this
     */
    public function add(ServiceProviderInterface $provider): ServiceProviderAggregateInterface;

    /**
     * @return bool
     */
    public function provides(string $id): bool;

    /**
     * @return void
     */
    public function register(string $service): void;
}
