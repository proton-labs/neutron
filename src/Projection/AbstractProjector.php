<?php

declare(strict_types=1);

namespace Neutron\Projection;

use Proton\Event\DomainEvent;
use ReflectionClass;

abstract class AbstractProjector implements Projector
{
    public function handle(DomainEvent $event): void
    {
        $reflection = new ReflectionClass($this);
        $methodName = 'apply' . (new ReflectionClass($event))->getShortName();

        if ($reflection->hasMethod($methodName)) {
            $method = $reflection->getMethod($methodName);
            $method->invoke($this, $event);
        }
    }

    public function reset(): void
    {
    }
}
