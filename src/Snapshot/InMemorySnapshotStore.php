<?php

declare(strict_types=1);

namespace Neutron\Snapshot;

use RuntimeException;

final class InMemorySnapshotStore implements SnapshotStore
{
    /** @var array<string, string> */
    private array $serializedSnapshots = [];

    public function save(Snapshot $snapshot): void
    {
        $this->serializedSnapshots[$snapshot->aggregateId] = serialize($snapshot);
    }

    public function load(string $aggregateId): ?Snapshot
    {
        $payload = $this->serializedSnapshots[$aggregateId] ?? null;

        if ($payload === null) {
            return null;
        }

        $restored = unserialize($payload);

        if (!$restored instanceof Snapshot) {
            throw new RuntimeException(sprintf('Corrupted snapshot payload for aggregate "%s".', $aggregateId));
        }

        return $restored;
    }
}
