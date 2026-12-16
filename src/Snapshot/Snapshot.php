<?php

declare(strict_types=1);

namespace Neutron\Snapshot;

use DateTimeImmutable;
use Neutron\Domain\EventSourcedAggregateRoot;

final readonly class Snapshot
{
    public DateTimeImmutable $createdAt;

    public function __construct(
        public string $aggregateId,
        public int $playhead,
        public EventSourcedAggregateRoot $aggregate,
        ?DateTimeImmutable $createdAt = null,
    ) {
        $this->createdAt = $createdAt ?? new DateTimeImmutable();
    }
}
