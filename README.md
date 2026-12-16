# Neutron

[![PDS Skeleton](https://img.shields.io/badge/pds-skeleton-blue.svg?style=flat)](https://github.com/php-pds/skeleton)
[![PHP Version](https://img.shields.io/badge/%5E8.6-blue?logo=php&label=php&color=%23777BB4)](https://php.net)
[![GitHub License](https://img.shields.io/github/license/proton-labs/proton)](LICENSE)

Event Sourcing, Event Store & Snapshots library built on top of **[proton-labs/proton](https://github.com)** for **PHP 8.6+**.

## Features

- **Event-Sourced Aggregates** — `EventSourcedAggregateRoot` extending `Proton\Domain\AggregateRoot` with `playhead` tracking, `replay()`, and `reconstituteFromHistory()`
- **PDO Persistence** — `PdoEventStore` and `PdoSnapshotStore` with `JsonEventSerializer` (SQLite, PostgreSQL, MySQL)
- **Event Store & Optimistic Concurrency** — `EventStore` contract, `ConcurrencyException`, and `InMemoryEventStore`
- **Snapshots** — `Snapshot` value object, `SnapshotStore` contract, and `InMemorySnapshotStore` with reference isolation
- **Projections & Read Models** — `Projector`, `AbstractProjector`, and `ProjectionManager` with full stream `rebuildAll()`
- **Projections & Read Models** — `Projector`, `AbstractProjector`, and `ProjectionManager` with full stream `rebuildAll()`
- **Generic Repository** — `EventSourcedRepository<T>` combining `EventStore`, interval-based `SnapshotStore`, and automatic `EventBus` publishing
- **Architecture & Quality** — verified with PHPStan (`level: max`), Deptrac, and PHPUnit 12

## Installation

```bash
composer require proton-labs/neutron
```

## Quick Start

### 1. Define an Event-Sourced Aggregate

```php
<?php

declare(strict_types=1);

use Neutron\Domain\EventSourcedAggregateRoot;
use Proton\Event\DomainEvent;

final readonly class WalletOpened extends DomainEvent
{
    public function __construct(string $aggregateId, public int $initialBalance)
    {
        parent::__construct($aggregateId);
    }
}

final readonly class MoneyDeposited extends DomainEvent
{
    public function __construct(string $aggregateId, public int $amount)
    {
        parent::__construct($aggregateId);
    }
}

final class Wallet extends EventSourcedAggregateRoot
{
    private string $id;
    private int $balance = 0;

    public static function open(string $id, int $initialBalance): self
    {
        $wallet = new self();
        $wallet->recordThat(new WalletOpened($id, $initialBalance));

        return $wallet;
    }

    public function deposit(int $amount): void
    {
        $this->recordThat(new MoneyDeposited($this->id, $amount));
    }

    public function aggregateId(): string
    {
        return $this->id;
    }

    public function balance(): int
    {
        return $this->balance;
    }

    protected function applyWalletOpened(WalletOpened $event): void
    {
        $this->id = $event->aggregateId;
        $this->balance = $event->initialBalance;
    }

    protected function applyMoneyDeposited(MoneyDeposited $event): void
    {
        $this->balance += $event->amount;
    }
}
```

### 2. Persist & Reconstitute with Snapshots and EventBus

```php
<?php

declare(strict_types=1);

use Neutron\EventStore\InMemoryEventStore;
use Neutron\Repository\EventSourcedRepository;
use Neutron\Snapshot\InMemorySnapshotStore;
use Proton\Bus\InMemoryEventBus;

$eventStore = new InMemoryEventStore();
$snapshotStore = new InMemorySnapshotStore();
$eventBus = new InMemoryEventBus();

/** @var EventSourcedRepository<Wallet> $repository */
$repository = new EventSourcedRepository(
    aggregateClass: Wallet::class,
    eventStore: $eventStore,
    eventBus: $eventBus,
    snapshotStore: $snapshotStore,
    snapshotInterval: 50,
);

$wallet = Wallet::open('wallet-100', 500);
$wallet->deposit(250);

// Appends events with optimistic concurrency check, saves snapshot every 50 events, and publishes to EventBus
$repository->save($wallet);

// Loads from latest snapshot (if any) and replays only remaining delta events
$restored = $repository->load('wallet-100');
```

### 3. Persist with PDO (SQLite, PostgreSQL, MySQL)

```php
<?php

declare(strict_types=1);

use Neutron\EventStore\PdoEventStore;
use Neutron\Repository\EventSourcedRepository;
use Neutron\Snapshot\PdoSnapshotStore;

$pdo = new PDO('sqlite::memory:');

$eventStore = new PdoEventStore($pdo);
$eventStore->createSchema();

$snapshotStore = new PdoSnapshotStore($pdo);
$snapshotStore->createSchema();

/** @var EventSourcedRepository<Wallet> $repository */
$repository = new EventSourcedRepository(
    aggregateClass: Wallet::class,
    eventStore: $eventStore,
    snapshotStore: $snapshotStore,
);
```

### 4. Projections & Read Model Rebuilds

```php
<?php

declare(strict_types=1);

use Neutron\Projection\AbstractProjector;
use Neutron\Projection\ProjectionManager;

final class WalletSummaryProjector extends AbstractProjector
{
    /** @var array<string, int> */
    private array $balances = [];

    public function reset(): void
    {
        $this->balances = [];
    }

    protected function applyWalletOpened(WalletOpened $event): void
    {
        $this->balances[$event->aggregateId] = $event->initialBalance;
    }

    protected function applyMoneyDeposited(MoneyDeposited $event): void
    {
        $this->balances[$event->aggregateId] = ($this->balances[$event->aggregateId] ?? 0) + $event->amount;
    }
}

$projector = new WalletSummaryProjector();

// Subscribe to live events on EventBus
$eventBus->subscribe(WalletOpened::class, $projector);
$eventBus->subscribe(MoneyDeposited::class, $projector);

// Or rebuild the entire read model from scratch using EventStore
$manager = new ProjectionManager($eventStore);
$manager->rebuildAll($projector);
```

### 4. Projections & Read Model Rebuilds

```php
<?php

declare(strict_types=1);

use Neutron\Projection\AbstractProjector;
use Neutron\Projection\ProjectionManager;

final class WalletSummaryProjector extends AbstractProjector
{
    /** @var array<string, int> */
    private array $balances = [];

    public function reset(): void
    {
        $this->balances = [];
    }

    protected function applyWalletOpened(WalletOpened $event): void
    {
        $this->balances[$event->aggregateId] = $event->initialBalance;
    }

    protected function applyMoneyDeposited(MoneyDeposited $event): void
    {
        $this->balances[$event->aggregateId] = ($this->balances[$event->aggregateId] ?? 0) + $event->amount;
    }
}

$projector = new WalletSummaryProjector();

// Subscribe to live events on EventBus
$eventBus->subscribe(WalletOpened::class, $projector);
$eventBus->subscribe(MoneyDeposited::class, $projector);

// Or rebuild the entire read model from scratch using EventStore
$manager = new ProjectionManager($eventStore);
$manager->rebuildAll($projector);
```

## Architecture & Documentation

- **[C4 Architecture Model](docs/architecture/c4-model.md)** — System Context, Ecosystem Containers, and Component diagrams
- **[Architecture Decision Records (ADRs)](docs/adr/README.md)** — key design decisions behind v2.0.0
- **[Layer Boundaries](deptrac.yaml)** — Deptrac dependency rules enforced in CI

## Development (Docker)

```bash
# Build the PHP 8.6 container
docker compose build

# Install dependencies
docker compose run --rm php composer install

# Run all quality checks (PHPStan + Deptrac + PHPUnit)
docker compose run --rm php composer check
```

## License

[![GitHub License](https://img.shields.io/github/license/proton-labs/proton)](LICENSE)
