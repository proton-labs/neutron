<?php

declare(strict_types=1);

namespace Neutron\EventStore;

use Proton\Event\DomainEvent;

interface GlobalStreamEventStore extends EventStore
{
    /**
     * @return iterable<DomainEvent>
     */
    public function loadAll(): iterable;
}
