<?php

declare(strict_types=1);

namespace Neutron\Serialization;

use BackedEnum;
use DateTime;
use DateTimeImmutable;
use DateTimeInterface;
use Proton\Event\DomainEvent;
use ReflectionClass;
use ReflectionNamedType;
use ReflectionProperty;
use ReflectionType;
use RuntimeException;
use stdClass;
use UnitEnum;

final readonly class JsonEventSerializer implements EventSerializer
{
    private const string DATE_FORMAT = 'Y-m-d\TH:i:s.uP';

    public function serialize(DomainEvent $event): string
    {
        /** @var array<string, mixed> $data */
        $data = $this->normalizeObject($event);

        return json_encode($data, JSON_THROW_ON_ERROR);
    }

    public function deserialize(string $eventClass, string $payload): DomainEvent
    {
        /** @var mixed $decoded */
        $decoded = json_decode($payload, true, 512, JSON_THROW_ON_ERROR);

        if (!is_array($decoded)) {
            throw new RuntimeException(sprintf('Invalid JSON payload for event "%s".', $eventClass));
        }

        /** @var array<string, mixed> $decoded */
        $event = $this->denormalizeObject($eventClass, $decoded);

        if (!$event instanceof DomainEvent) {
            throw new RuntimeException(sprintf('Deserialized class "%s" is not a DomainEvent.', $eventClass));
        }

        return $event;
    }

    private function normalizeValue(mixed $value): mixed
    {
        if ($value === null || is_scalar($value)) {
            return $value;
        }

        if ($value instanceof DateTimeInterface) {
            return $value->format(self::DATE_FORMAT);
        }

        if ($value instanceof BackedEnum) {
            return $value->value;
        }

        if ($value instanceof UnitEnum) {
            return $value->name;
        }

        if (is_array($value)) {
            return array_map($this->normalizeValue(...), $value);
        }

        if (is_object($value)) {
            return $this->normalizeObject($value);
        }

        throw new RuntimeException(sprintf('Unsupported value type "%s" in event serialization.', get_debug_type($value)));
    }

    /**
     * @return array<string, mixed>
     */
    private function normalizeObject(object $object): array
    {
        if ($object instanceof stdClass) {
            /** @var array<string, mixed> $vars */
            $vars = get_object_vars($object);

            return array_map($this->normalizeValue(...), $vars);
        }

        $reflection = new ReflectionClass($object);
        $data = [];

        foreach ($reflection->getProperties() as $property) {
            if (!$property->isInitialized($object)) {
                continue;
            }

            $data[$property->getName()] = $this->normalizeValue($property->getValue($object));
        }

        return $data;
    }

    /**
     * @param class-string $className
     * @param array<string, mixed> $data
     */
    private function denormalizeObject(string $className, array $data): object
    {
        if ($className === stdClass::class) {
            return $this->denormalizeStdClass($data);
        }

        $reflection = new ReflectionClass($className);
        $instance = $reflection->newInstanceWithoutConstructor();

        foreach ($reflection->getProperties() as $property) {
            $name = $property->getName();

            if (!array_key_exists($name, $data)) {
                continue;
            }

            $denormalized = $this->denormalizePropertyValue($property, $data[$name]);

            if ($property->isReadOnly() && $property->isInitialized($instance)) {
                if ($property->getValue($instance) === $denormalized) {
                    continue;
                }

                $property->setRawValue($instance, $denormalized);
                continue;
            }

            $property->setValue($instance, $denormalized);
        }

        return $instance;
    }

    /**
     * @param array<string, mixed> $data
     */
    private function denormalizeStdClass(array $data): stdClass
    {
        $obj = new stdClass();

        foreach ($data as $key => $val) {
            $obj->{$key} = $this->denormalizeStdClassValue($val);
        }

        return $obj;
    }

    private function denormalizeStdClassValue(mixed $value): mixed
    {
        if (!is_array($value)) {
            return $value;
        }

        if (array_is_list($value)) {
            return array_map($this->denormalizeStdClassValue(...), $value);
        }

        /** @var array<string, mixed> $value */
        return $this->denormalizeStdClass($value);
    }

    private function denormalizePropertyValue(ReflectionProperty $property, mixed $rawValue): mixed
    {
        if ($rawValue === null) {
            return null;
        }

        $type = $property->getType();

        return $this->denormalizeForType($type, $rawValue);
    }

    private function denormalizeForType(?ReflectionType $type, mixed $rawValue): mixed
    {
        if (!$type instanceof ReflectionNamedType || $type->isBuiltin()) {
            return $rawValue;
        }

        /** @var class-string $typeName */
        $typeName = $type->getName();

        if ($typeName === DateTime::class && is_string($rawValue)) {
            return new DateTime($rawValue);
        }

        if (($typeName === DateTimeInterface::class || is_a($typeName, DateTimeImmutable::class, true)) && is_string($rawValue)) {
            return new DateTimeImmutable($rawValue);
        }

        if (is_a($typeName, BackedEnum::class, true) && (is_int($rawValue) || is_string($rawValue))) {
            return $typeName::from($rawValue);
        }

        if (is_a($typeName, UnitEnum::class, true) && is_string($rawValue)) {
            foreach ($typeName::cases() as $case) {
                if ($case->name === $rawValue) {
                    return $case;
                }
            }
        }

        if (is_array($rawValue)) {
            /** @var array<string, mixed> $rawValue */
            return $this->denormalizeObject($typeName, $rawValue);
        }

        return $rawValue;
    }
}
