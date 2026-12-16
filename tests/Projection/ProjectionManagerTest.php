<?php

declare(strict_types=1);

namespace Neutron\Tests\Projection;

use Neutron\EventStore\InMemoryEventStore;
use Neutron\Projection\AbstractProjector;
use Neutron\Projection\ProjectionManager;
use Neutron\Repository\EventSourcedRepository;
use Neutron\Tests\Repository\MoneyDeposited;
use Neutron\Tests\Repository\TestWallet;
use Neutron\Tests\Repository\WalletCreated;
use PHPUnit\Framework\TestCase;
use Proton\Bus\InMemoryEventBus;

final class ProjectionManagerTest extends TestCase
{
    public function testProjectsLiveEventsAndRebuildsReadModelFromEventStore(): void
    {
        $eventStore = new InMemoryEventStore();
        $eventBus = new InMemoryEventBus();

        $readModel = new WalletBalanceReadModel();

        $eventBus->subscribe(WalletCreated::class, $readModel);
        $eventBus->subscribe(MoneyDeposited::class, $readModel);

        /** @var EventSourcedRepository<TestWallet> $repository */
        $repository = new EventSourcedRepository(TestWallet::class, $eventStore, $eventBus);

        $wallet1 = TestWallet::open('w-1', 100);
        $wallet1->deposit(50);
        $repository->save($wallet1);

        $wallet2 = TestWallet::open('w-2', 300);
        $repository->save($wallet2);

        // Live read model ma aktualne salda
        self::assertSame(['w-1' => 150, 'w-2' => 300], $readModel->balances());

        // Symulujemy utratę/uszkodzenie Read Modelu i przebudowujemy go ze strumienia EventStore
        $corruptedReadModel = new WalletBalanceReadModel();
        $manager = new ProjectionManager($eventStore);
        $manager->rebuild($corruptedReadModel, ['w-1', 'w-2']);

        self::assertSame(['w-1' => 150, 'w-2' => 300], $corruptedReadModel->balances());
    }

    public function testRebuildsAllEventsGloballyAcrossAggregatesIncludingSqlitePdo(): void
    {
        $pdo = new \PDO('sqlite::memory:');
        $pdoStore = new \Neutron\EventStore\PdoEventStore($pdo);
        $pdoStore->createSchema();

        /** @var EventSourcedRepository<TestWallet> $repository */
        $repository = new EventSourcedRepository(TestWallet::class, $pdoStore);

        $w1 = TestWallet::open('pdo-1', 50);
        $w2 = TestWallet::open('pdo-2', 120);
        $w1->deposit(30);

        $repository->save($w1);
        $repository->save($w2);

        $readModel = new WalletBalanceReadModel();
        $manager = new ProjectionManager($pdoStore);
        $manager->rebuildAll($readModel);

        self::assertSame(['pdo-1' => 80, 'pdo-2' => 120], $readModel->balances());
    }

    public function testThrowsWhenRebuildAllCalledWithStoreNotSupportingGlobalStream(): void
    {
        $basicStore = new class implements \Neutron\EventStore\EventStore {
            public function append(string $aggregateId, array $events, ?int $expectedPlayhead = null): void {}

            public function load(string $aggregateId, int $fromPlayhead = 0): array
            {
                return [];
            }
        };

        $manager = new ProjectionManager($basicStore);

        $this->expectException(\InvalidArgumentException::class);
        $manager->rebuildAll(new WalletBalanceReadModel());
    }
}

final class WalletBalanceReadModel extends AbstractProjector
{
    /** @var array<string, int> */
    private array $balances = [];

    public function reset(): void
    {
        $this->balances = [];
    }

    /**
     * @return array<string, int>
     */
    public function balances(): array
    {
        return $this->balances;
    }

    protected function applyWalletCreated(WalletCreated $event): void
    {
        $this->balances[$event->aggregateId] = $event->initialBalance;
    }

    protected function applyMoneyDeposited(MoneyDeposited $event): void
    {
        $this->balances[$event->aggregateId] = ($this->balances[$event->aggregateId] ?? 0) + $event->amount;
    }
}
