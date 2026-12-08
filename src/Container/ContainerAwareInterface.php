<?php
declare(strict_types=1);

namespace Cake\Container;

interface ContainerAwareInterface
{
    public function getContainer(): ContainerInterface;

    /**
     * @return $this
     */
    public function setContainer(ContainerInterface $container): self;
}
