<?php

declare(strict_types=1);

namespace Neutron\Snapshot;

use Neutron\Domain\EventSourcedAggregateRoot;

final class InMemorySnapshotStore implements SnapshotStore
{
    /** @var array<string, array{aggregateId: string, playhead: int, payload: string, createdAt: \DateTimeImmutable}> */
    private array $snapshots = [];

    public function save(Snapshot $snapshot): void
    {
        $this->snapshots[$snapshot->aggregateId] = [
            'aggregateId' => $snapshot->aggregateId,
            'playhead' => $snapshot->playhead,
            'payload' => serialize($snapshot->aggregate),
            'createdAt' => $snapshot->createdAt,
        ];
    }

    public function load(string $aggregateId): ?Snapshot
    {
        $record = $this->snapshots[$aggregateId] ?? null;

        if ($record === null) {
            return null;
        }

        $aggregate = unserialize($record['payload']);
        assert($aggregate instanceof EventSourcedAggregateRoot);

        return new Snapshot(
            $record['aggregateId'],
            $record['playhead'],
            $aggregate,
            $record['createdAt'],
        );
    }
}
