<?php

declare(strict_types=1);

namespace Neutron\Tests\Snapshot;

use Neutron\Domain\EventSourcedAggregateRoot;
use Neutron\Snapshot\InMemorySnapshotStore;
use Neutron\Snapshot\Snapshot;
use PHPUnit\Framework\TestCase;
use Proton\Event\DomainEvent;
use stdClass;

final class InMemorySnapshotStoreTest extends TestCase
{
    public function testIsolatesNestedMutableObjectsInsideSnapshots(): void
    {
        $store = new InMemorySnapshotStore();
        $aggregate = MutableNestedAggregate::create('agg-1', 'initial');

        $store->save(new Snapshot('agg-1', 0, $aggregate));

        // Mutujemy zagnieżdżony obiekt po zapisaniu snapshotu
        $aggregate->mutateNested('mutated-after-save');

        $loaded = $store->load('agg-1');
        self::assertNotNull($loaded);
        self::assertInstanceOf(MutableNestedAggregate::class, $loaded->aggregate);
        self::assertSame('initial', $loaded->aggregate->nestedLabel());

        // Mutujemy obiekt zwrócony przez load() i sprawdzamy ponowny odczyt
        $loaded->aggregate->mutateNested('mutated-after-load');
        $reloaded = $store->load('agg-1');
        self::assertNotNull($reloaded);
        self::assertInstanceOf(MutableNestedAggregate::class, $reloaded->aggregate);
        self::assertSame('initial', $reloaded->aggregate->nestedLabel());
    }
}

final readonly class NestedCreated extends DomainEvent
{
    public function __construct(string $aggregateId, public string $label)
    {
        parent::__construct($aggregateId);
    }
}

final class MutableNestedAggregate extends EventSourcedAggregateRoot
{
    private string $id;
    private stdClass $nested;

    public static function create(string $id, string $label): self
    {
        $self = new self();
        $self->recordThat(new NestedCreated($id, $label));

        return $self;
    }

    public function mutateNested(string $newLabel): void
    {
        $this->nested->label = $newLabel;
    }

    public function nestedLabel(): string
    {
        /** @var string $label */
        $label = $this->nested->label;

        return $label;
    }

    public function aggregateId(): string
    {
        return $this->id;
    }

    protected function applyNestedCreated(NestedCreated $event): void
    {
        $this->id = $event->aggregateId;
        $this->nested = new stdClass();
        $this->nested->label = $event->label;
    }
}
