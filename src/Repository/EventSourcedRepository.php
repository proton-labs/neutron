<?php

declare(strict_types=1);

namespace Neutron\Repository;

use InvalidArgumentException;
use Neutron\Domain\EventSourcedAggregateRoot;
use Neutron\EventStore\EventStore;
use Neutron\Snapshot\Snapshot;
use Neutron\Snapshot\SnapshotStore;
use Proton\Event\DomainEvent;
use Proton\Event\EventBus;

/**
 * @template T of EventSourcedAggregateRoot
 */
final class EventSourcedRepository
{
    /** @var array<string, list<DomainEvent>> */
    private array $uncommittedPostAppend = [];

    /**
     * @param class-string<T> $aggregateClass
     */
    public function __construct(
        private readonly string $aggregateClass,
        private readonly EventStore $eventStore,
        private readonly ?EventBus $eventBus = null,
        private readonly ?SnapshotStore $snapshotStore = null,
        private readonly int $snapshotInterval = 50,
    ) {
        if ($this->snapshotInterval < 1) {
            throw new InvalidArgumentException('Snapshot interval must be at least 1.');
        }
    }

    /**
     * @param T $aggregate
     */
    public function save(EventSourcedAggregateRoot $aggregate): void
    {
        if (!$aggregate instanceof $this->aggregateClass) {
            throw new InvalidArgumentException(sprintf(
                'Expected aggregate of type %s, got %s.',
                $this->aggregateClass,
                $aggregate::class,
            ));
        }

        $aggregateId = $aggregate->aggregateId();
        $newEvents = $aggregate->pullEvents();
        $pendingPostAppend = $this->uncommittedPostAppend[$aggregateId] ?? [];

        if ($newEvents === [] && $pendingPostAppend === []) {
            return;
        }

        $currentPlayhead = $aggregate->playhead();
        $allEvents = [...$pendingPostAppend, ...$newEvents];
        $previousPlayhead = $currentPlayhead - count($allEvents);

        if ($newEvents !== []) {
            $expectedAppendPlayhead = $currentPlayhead - count($newEvents);

            try {
                $this->eventStore->append($aggregateId, $newEvents, $expectedAppendPlayhead);
            } catch (\Throwable $e) {
                $aggregate->restoreEvents($newEvents);
                throw $e;
            }

            $this->uncommittedPostAppend[$aggregateId] = $allEvents;
        }

        if ($this->snapshotStore !== null && $this->shouldTakeSnapshot($previousPlayhead, $currentPlayhead)) {
            $this->snapshotStore->save(new Snapshot($aggregateId, $currentPlayhead, $aggregate));
        }

        $this->eventBus?->publish(...$allEvents);

        unset($this->uncommittedPostAppend[$aggregateId]);
    }

    /**
     * @return T
     * @throws AggregateNotFoundException
     */
    public function load(string $aggregateId): EventSourcedAggregateRoot
    {
        $snapshot = $this->snapshotStore?->load($aggregateId);

        if ($snapshot !== null && $snapshot->aggregate instanceof $this->aggregateClass) {
            $aggregate = $snapshot->aggregate;
            $deltaEvents = $this->eventStore->load($aggregateId, fromPlayhead: $snapshot->playhead + 1);

            if ($deltaEvents !== []) {
                $aggregate->replay($deltaEvents);
            }

            return $aggregate;
        }

        $events = $this->eventStore->load($aggregateId);

        if ($events === []) {
            throw AggregateNotFoundException::withId($this->aggregateClass, $aggregateId);
        }

        return ($this->aggregateClass)::reconstituteFromHistory($events);
    }

    private function shouldTakeSnapshot(int $previousPlayhead, int $currentPlayhead): bool
    {
        $previousBucket = intdiv(max(0, $previousPlayhead + 1), $this->snapshotInterval);
        $currentBucket = intdiv($currentPlayhead + 1, $this->snapshotInterval);

        return $currentBucket > $previousBucket;
    }
}
