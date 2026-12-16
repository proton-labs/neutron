<?php

declare(strict_types=1);

namespace Neutron\Serialization;

use Proton\Event\DomainEvent;

interface EventSerializer
{
    public function serialize(DomainEvent $event): string;

    /**
     * @param class-string<DomainEvent> $eventClass
     */
    public function deserialize(string $eventClass, string $payload): DomainEvent;
}
