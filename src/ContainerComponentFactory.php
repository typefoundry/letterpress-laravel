<?php

namespace Typefoundry\LetterpressLaravel;

use Illuminate\Contracts\Container\Container;
use Typefoundry\Letterpress\Component\ComponentFactoryInterface;

/**
 * The components with a class, with their services: new ones for each tag.
 *
 * @internal
 */
final readonly class ContainerComponentFactory implements ComponentFactoryInterface
{
    public function __construct(
        private Container $container,
    ) {
    }

    public function create(string $class): object
    {
        return $this->container->make($class);
    }
}
