<?php

declare(strict_types=1);

namespace Neutron\Tests\Serialization;

use DateTimeImmutable;
use Neutron\Serialization\JsonEventSerializer;
use PHPUnit\Framework\TestCase;
use Proton\Event\DomainEvent;
use stdClass;

final class JsonEventSerializerTest extends TestCase
{
    public function testSerializesAndDeserializesNestedValueObjectsEnumsDatesWithMicrosecondsAndDefaults(): void
    {
        $serializer = new JsonEventSerializer();

        $meta = new stdClass();
        $meta->source = 'api';

        $preciseDate = new DateTimeImmutable('2026-12-16T21:15:30.654321+00:00');

        $event = new OrderSubmitted(
            aggregateId: 'ord-500',
            total: new Money(1999, 'PLN'),
            status: OrderStatus::Confirmed,
            metadata: $meta,
            occurredAt: $preciseDate,
            priority: 'high',
        );

        $json = $serializer->serialize($event);
        $restored = $serializer->deserialize(OrderSubmitted::class, $json);

        self::assertInstanceOf(OrderSubmitted::class, $restored);
        self::assertSame('ord-500', $restored->aggregateId);
        self::assertSame(1999, $restored->total->amount);
        self::assertSame('PLN', $restored->total->currency);
        self::assertSame(OrderStatus::Confirmed, $restored->status);
        self::assertSame('api', $restored->metadata->source);
        self::assertSame('2026-12-16T21:15:30.654321+00:00', $restored->occurredAt->format('Y-m-d\TH:i:s.uP'));
        self::assertSame('high', $restored->priority);
    }
}

enum OrderStatus: string
{
    case Pending = 'pending';
    case Confirmed = 'confirmed';
}

final readonly class Money
{
    public function __construct(
        public int $amount,
        public string $currency,
    ) {}
}

final readonly class OrderSubmitted extends DomainEvent
{
    public function __construct(
        string $aggregateId,
        public Money $total,
        public OrderStatus $status,
        public stdClass $metadata,
        ?DateTimeImmutable $occurredAt = null,
        public string $priority = 'normal',
    ) {
        parent::__construct($aggregateId, $occurredAt);
    }
}
