<?php

declare(strict_types=1);

namespace Neutron\Serialization;

use DateTimeImmutable;
use InvalidArgumentException;
use Proton\Event\DomainEvent;
use ReflectionClass;
use ReflectionNamedType;
use RuntimeException;

final readonly class JsonEventSerializer implements EventSerializer
{
    public function serialize(DomainEvent $event): string
    {
        $reflection = new ReflectionClass($event);
        $data = [];

        foreach ($reflection->getProperties() as $property) {
            $value = $property->getValue($event);
            $data[$property->getName()] = $value instanceof DateTimeImmutable
                ? $value->format(DateTimeImmutable::ATOM)
                : $value;
        }

        return json_encode($data, JSON_THROW_ON_ERROR);
    }

    public function deserialize(string $eventClass, string $payload): DomainEvent
    {
        if (!is_a($eventClass, DomainEvent::class, true)) {
            throw new InvalidArgumentException(sprintf('Class "%s" must extend %s.', $eventClass, DomainEvent::class));
        }

        /** @var mixed $decoded */
        $decoded = json_decode($payload, true, 512, JSON_THROW_ON_ERROR);

        if (!is_array($decoded)) {
            throw new RuntimeException(sprintf('Invalid JSON payload for event "%s".', $eventClass));
        }

        $reflection = new ReflectionClass($eventClass);
        $instance = $reflection->newInstanceWithoutConstructor();

        foreach ($reflection->getProperties() as $property) {
            $name = $property->getName();

            if (!array_key_exists($name, $decoded)) {
                continue;
            }

            $rawValue = $decoded[$name];
            $type = $property->getType();

            if ($type instanceof ReflectionNamedType && $type->getName() === DateTimeImmutable::class && is_string($rawValue)) {
                $rawValue = new DateTimeImmutable($rawValue);
            }

            $property->setValue($instance, $rawValue);
        }

        return $instance;
    }
}
