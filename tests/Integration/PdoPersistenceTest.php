<?php

declare(strict_types=1);

namespace Neutron\Tests\Integration;

use Neutron\EventStore\ConcurrencyException;
use Neutron\EventStore\PdoEventStore;
use Neutron\Repository\EventSourcedRepository;
use Neutron\Snapshot\PdoSnapshotStore;
use Neutron\Tests\Repository\TestWallet;
use PDO;
use PHPUnit\Framework\TestCase;

final class PdoPersistenceTest extends TestCase
{
    public function testPersistsAndRestoresAggregateWithSqlitePdoStores(): void
    {
        $pdo = new PDO('sqlite::memory:');

        $eventStore = new PdoEventStore($pdo);
        $eventStore->createSchema();

        $snapshotStore = new PdoSnapshotStore($pdo);
        $snapshotStore->createSchema();

        /** @var EventSourcedRepository<TestWallet> $repository */
        $repository = new EventSourcedRepository(
            aggregateClass: TestWallet::class,
            eventStore: $eventStore,
            snapshotStore: $snapshotStore,
            snapshotInterval: 2,
        );

        $wallet = TestWallet::open('pdo-wallet-1', 200);
        $wallet->deposit(50);
        $repository->save($wallet);

        // Snapshot powinien zostać zapisany na playhead = 1
        $snapshot = $snapshotStore->load('pdo-wallet-1');
        self::assertNotNull($snapshot);
        self::assertSame(1, $snapshot->playhead);

        // Kolejne zdarzenie po snapshocie (playhead = 2)
        $wallet->deposit(75);
        $repository->save($wallet);

        $restored = $repository->load('pdo-wallet-1');
        self::assertSame(325, $restored->balance());
        self::assertSame(2, $restored->playhead());
    }

    public function testThrowsConcurrencyExceptionOnConcurrentPdoWrite(): void
    {
        $pdo = new PDO('sqlite::memory:');
        $eventStore = new PdoEventStore($pdo);
        $eventStore->createSchema();

        /** @var EventSourcedRepository<TestWallet> $repository */
        $repository = new EventSourcedRepository(TestWallet::class, $eventStore);

        $wallet = TestWallet::open('pdo-race', 100);
        $repository->save($wallet);

        $first = $repository->load('pdo-race');
        $second = $repository->load('pdo-race');

        $first->deposit(10);
        $second->deposit(20);

        $repository->save($first);

        $this->expectException(ConcurrencyException::class);
        $repository->save($second);
    }
}
