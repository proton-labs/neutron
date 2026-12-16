<?php

declare(strict_types=1);

namespace Neutron\Snapshot;

use DateTimeImmutable;
use Neutron\Domain\EventSourcedAggregateRoot;
use PDO;
use RuntimeException;

final readonly class PdoSnapshotStore implements SnapshotStore
{
    public function __construct(
        private PDO $pdo,
        private string $tableName = 'neutron_snapshots',
    ) {
        $this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    }

    public function createSchema(): void
    {
        $driver = $this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        $payloadType = $driver === 'mysql' ? 'LONGTEXT' : 'TEXT';

        $sql = sprintf(
            'CREATE TABLE IF NOT EXISTS %s (
                aggregate_id VARCHAR(191) PRIMARY KEY,
                playhead INT NOT NULL,
                payload %s NOT NULL,
                created_at VARCHAR(64) NOT NULL
            )',
            $this->tableName,
            $payloadType,
        );

        $this->pdo->exec($sql);
    }

    public function save(Snapshot $snapshot): void
    {
        $payload = base64_encode(serialize($snapshot->aggregate));
        $createdAt = $snapshot->createdAt->format(DateTimeImmutable::ATOM);
        $driver = $this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME);

        $sql = match ($driver) {
            'mysql' => sprintf(
                'INSERT INTO %s (aggregate_id, playhead, payload, created_at) VALUES (:aggregate_id, :playhead, :payload, :created_at)
                 ON DUPLICATE KEY UPDATE playhead = VALUES(playhead), payload = VALUES(payload), created_at = VALUES(created_at)',
                $this->tableName,
            ),
            default => sprintf(
                'INSERT INTO %s (aggregate_id, playhead, payload, created_at) VALUES (:aggregate_id, :playhead, :payload, :created_at)
                 ON CONFLICT (aggregate_id) DO UPDATE SET playhead = excluded.playhead, payload = excluded.payload, created_at = excluded.created_at',
                $this->tableName,
            ),
        };

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([
            'aggregate_id' => $snapshot->aggregateId,
            'playhead' => $snapshot->playhead,
            'payload' => $payload,
            'created_at' => $createdAt,
        ]);
    }

    public function load(string $aggregateId): ?Snapshot
    {
        $stmt = $this->pdo->prepare(sprintf(
            'SELECT playhead, payload, created_at FROM %s WHERE aggregate_id = :aggregate_id',
            $this->tableName,
        ));
        $stmt->execute(['aggregate_id' => $aggregateId]);

        /** @var array{playhead: int|string, payload: string, created_at: string}|false $row */
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($row === false) {
            return null;
        }

        $binary = base64_decode($row['payload'], true);

        if ($binary === false) {
            throw new RuntimeException(sprintf('Invalid base64 snapshot payload for aggregate "%s".', $aggregateId));
        }

        $aggregate = unserialize($binary);

        if (!$aggregate instanceof EventSourcedAggregateRoot) {
            throw new RuntimeException(sprintf('Corrupted snapshot aggregate for "%s".', $aggregateId));
        }

        return new Snapshot(
            aggregateId: $aggregateId,
            playhead: (int) $row['playhead'],
            aggregate: $aggregate,
            createdAt: new DateTimeImmutable($row['created_at']),
        );
    }
}
