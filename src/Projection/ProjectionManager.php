<?php

declare(strict_types=1);

namespace Neutron\Projection;

use InvalidArgumentException;
use Neutron\EventStore\EventStore;
use Neutron\EventStore\GlobalStreamEventStore;
use Proton\Event\DomainEvent;

final readonly class ProjectionManager
{
    public function __construct(
        private EventStore $eventStore,
    ) {}

    public function rebuildAll(Projector $projector): void
    {
        if (!$this->eventStore instanceof GlobalStreamEventStore) {
            throw new InvalidArgumentException(sprintf(
                'EventStore "%s" must implement %s to support rebuildAll().',
                $this->eventStore::class,
                GlobalStreamEventStore::class,
            ));
        }

        $projector->reset();
        $this->projectEvents($projector, $this->eventStore->loadAll());
    }

    /**
     * @param iterable<string> $aggregateIds
     */
    public function rebuild(Projector $projector, iterable $aggregateIds): void
    {
        $projector->reset();

        foreach ($aggregateIds as $aggregateId) {
            $events = $this->eventStore->load($aggregateId);
            $this->projectEvents($projector, $events);
        }
    }

    /**
     * @param iterable<DomainEvent> $events
     */
    public function projectEvents(Projector $projector, iterable $events): void
    {
        foreach ($events as $event) {
            $projector->handle($event);
        }
    }
}
