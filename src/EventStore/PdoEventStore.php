<?php

declare(strict_types=1);

namespace Neutron\EventStore;

use Neutron\Serialization\EventSerializer;
use Neutron\Serialization\JsonEventSerializer;
use PDO;
use PDOException;
use Proton\Event\DomainEvent;
use RuntimeException;
use Throwable;

final readonly class PdoEventStore implements GlobalStreamEventStore
{
    public function __construct(
        private PDO $pdo,
        private EventSerializer $serializer = new JsonEventSerializer(),
        private string $tableName = 'neutron_events',
        private int $batchSize = 500,
    ) {
        $this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    }

    public function createSchema(): void
    {
        $driver = $this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME);

        $idColumn = match ($driver) {
            'pgsql' => 'BIGSERIAL PRIMARY KEY',
            'sqlite' => 'INTEGER PRIMARY KEY AUTOINCREMENT',
            default => 'BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY',
        };

        $payloadType = $driver === 'mysql' ? 'LONGTEXT' : 'TEXT';

        $sql = sprintf(
            'CREATE TABLE IF NOT EXISTS %s (
                id %s,
                aggregate_id VARCHAR(191) NOT NULL,
                playhead INT NOT NULL,
                event_type VARCHAR(255) NOT NULL,
                payload %s NOT NULL,
                occurred_at VARCHAR(64) NOT NULL,
                UNIQUE (aggregate_id, playhead)
            )',
            $this->tableName,
            $idColumn,
            $payloadType,
        );

        $this->pdo->exec($sql);
    }

    public function append(string $aggregateId, array $events, ?int $expectedPlayhead = null): void
    {
        if ($events === []) {
            return;
        }

        $startedTransaction = !$this->pdo->inTransaction();

        if ($startedTransaction) {
            $this->pdo->beginTransaction();
        }

        try {
            $actualPlayhead = $this->fetchCurrentPlayhead($aggregateId);

            if ($expectedPlayhead !== null && $actualPlayhead !== $expectedPlayhead) {
                throw ConcurrencyException::versionMismatch($aggregateId, $expectedPlayhead, $actualPlayhead);
            }

            $stmt = $this->pdo->prepare(sprintf(
                'INSERT INTO %s (aggregate_id, playhead, event_type, payload, occurred_at) VALUES (:aggregate_id, :playhead, :event_type, :payload, :occurred_at)',
                $this->tableName,
            ));

            $nextPlayhead = $actualPlayhead;

            foreach ($events as $event) {
                $nextPlayhead++;
                $stmt->execute([
                    'aggregate_id' => $aggregateId,
                    'playhead' => $nextPlayhead,
                    'event_type' => $event::class,
                    'payload' => $this->serializer->serialize($event),
                    'occurred_at' => $event->occurredAt->format('Y-m-d\TH:i:s.uP'),
                ]);
            }

            if ($startedTransaction) {
                $this->pdo->commit();
            }
        } catch (PDOException $e) {
            if ($startedTransaction) {
                $this->pdo->rollBack();
            }

            if ($e->getCode() === '23000' || $e->getCode() === '23505') {
                throw new ConcurrencyException(
                    sprintf('Concurrency conflict for aggregate "%s" at expected playhead %d.', $aggregateId, $expectedPlayhead ?? -1),
                    0,
                    $e,
                );
            }

            throw $e;
        } catch (Throwable $e) {
            if ($startedTransaction) {
                $this->pdo->rollBack();
            }

            throw $e;
        }
    }

    public function load(string $aggregateId, int $fromPlayhead = 0): array
    {
        $stmt = $this->pdo->prepare(sprintf(
            'SELECT event_type, payload FROM %s WHERE aggregate_id = :aggregate_id AND playhead >= :from_playhead ORDER BY playhead ASC',
            $this->tableName,
        ));

        $stmt->execute([
            'aggregate_id' => $aggregateId,
            'from_playhead' => max(0, $fromPlayhead),
        ]);

        /** @var list<array{event_type: string, payload: string}> $rows */
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        $events = [];

        foreach ($rows as $row) {
            $events[] = $this->deserializeRow($row);
        }

        return $events;
    }

    public function loadAll(): iterable
    {
        $lastId = 0;
        $limit = max(1, $this->batchSize);

        $stmt = $this->pdo->prepare(sprintf(
            'SELECT id, event_type, payload FROM %s WHERE id > :last_id ORDER BY id ASC LIMIT %d',
            $this->tableName,
            $limit,
        ));

        while (true) {
            $stmt->execute(['last_id' => $lastId]);

            /** @var list<array{id: int|string, event_type: string, payload: string}> $rows */
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

            if ($rows === []) {
                break;
            }

            foreach ($rows as $row) {
                $lastId = (int) $row['id'];
                yield $this->deserializeRow($row);
            }

            if (count($rows) < $limit) {
                break;
            }
        }
    }

    /**
     * @param array{event_type: string, payload: string} $row
     */
    private function deserializeRow(array $row): DomainEvent
    {
        $eventClass = $row['event_type'];

        if (!is_a($eventClass, DomainEvent::class, true)) {
            throw new RuntimeException(sprintf('Unknown or invalid event class "%s" stored in database.', $eventClass));
        }

        return $this->serializer->deserialize($eventClass, $row['payload']);
    }

    private function fetchCurrentPlayhead(string $aggregateId): int
    {
        $stmt = $this->pdo->prepare(sprintf(
            'SELECT MAX(playhead) FROM %s WHERE aggregate_id = :aggregate_id',
            $this->tableName,
        ));
        $stmt->execute(['aggregate_id' => $aggregateId]);

        /** @var int|string|null $max */
        $max = $stmt->fetchColumn();

        return $max === null ? -1 : (int) $max;
    }
}
