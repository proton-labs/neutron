<?php

declare(strict_types=1);

namespace Neutron\Tests\EventStore;

use Neutron\EventStore\ConcurrencyException;
use Neutron\EventStore\InMemoryEventStore;
use PHPUnit\Framework\TestCase;
use Proton\Event\DomainEvent;

final class InMemoryEventStoreTest extends TestCase
{
    public function testAppendsAndLoadsEventsFromSpecificPlayhead(): void
    {
        $store = new InMemoryEventStore();
        $e0 = new TestNumberAdded('acc-1', 10);
        $e1 = new TestNumberAdded('acc-1', 20);
        $e2 = new TestNumberAdded('acc-1', 30);

        $store->append('acc-1', [$e0, $e1], expectedPlayhead: -1);
        $store->append('acc-1', [$e2], expectedPlayhead: 1);

        self::assertSame([$e0, $e1, $e2], $store->load('acc-1'));
        self::assertSame([$e2], $store->load('acc-1', fromPlayhead: 2));
        self::assertSame([], $store->load('unknown-id'));
    }

    public function testThrowsConcurrencyExceptionOnPlayheadMismatch(): void
    {
        $store = new InMemoryEventStore();
        $store->append('acc-1', [new TestNumberAdded('acc-1', 10)], expectedPlayhead: -1);

        $this->expectException(ConcurrencyException::class);
        $store->append('acc-1', [new TestNumberAdded('acc-1', 99)], expectedPlayhead: -1);
    }
}

final readonly class TestNumberAdded extends DomainEvent
{
    public function __construct(string $aggregateId, public int $amount)
    {
        parent::__construct($aggregateId);
    }
}
