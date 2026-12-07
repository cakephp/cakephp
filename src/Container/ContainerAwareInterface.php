<?php
declare(strict_types=1);

namespace Cake\Container;

interface ContainerAwareInterface
{
    public function getContainer(): ContainerInterface;

    /**
     * @param \Cake\Container\ContainerInterface $container
     * @return $this
     */
    public function setContainer(ContainerInterface $container): self;
}
