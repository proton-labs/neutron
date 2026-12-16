<?php

declare(strict_types=1);

namespace Neutron\Tests\Serialization;

use Neutron\Serialization\JsonEventSerializer;
use PHPUnit\Framework\TestCase;
use Proton\Event\DomainEvent;
use stdClass;

final class JsonEventSerializerTest extends TestCase
{
    public function testSerializesAndDeserializesNestedValueObjectsEnumsAndStdClass(): void
    {
        $serializer = new JsonEventSerializer();

        $meta = new stdClass();
        $meta->source = 'api';

        $event = new OrderSubmitted(
            aggregateId: 'ord-500',
            total: new Money(1999, 'PLN'),
            status: OrderStatus::Confirmed,
            metadata: $meta,
        );

        $json = $serializer->serialize($event);
        $restored = $serializer->deserialize(OrderSubmitted::class, $json);

        self::assertInstanceOf(OrderSubmitted::class, $restored);
        self::assertSame('ord-500', $restored->aggregateId);
        self::assertInstanceOf(Money::class, $restored->total);
        self::assertSame(1999, $restored->total->amount);
        self::assertSame('PLN', $restored->total->currency);
        self::assertSame(OrderStatus::Confirmed, $restored->status);
        self::assertInstanceOf(stdClass::class, $restored->metadata);
        self::assertSame('api', $restored->metadata->source);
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
    ) {
        parent::__construct($aggregateId);
    }
}
