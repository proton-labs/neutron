# Changelog

All notable changes to this project will be documented in this file.

## - 2026-12-16

Complete rewrite targeting **PHP 8.6+** on top of `proton-labs/proton:^2.0`.

### Features

- **domain**: add `EventSourcedAggregateRoot` extending `Proton\Domain\AggregateRoot` with `playhead`, `replay()`, and `reconstituteFromHistory()`
- **event-store**: add `EventStore` contract, `ConcurrencyException`, and `InMemoryEventStore` with optimistic concurrency control
- **snapshot**: add `Snapshot` value object, `SnapshotStore` contract, and `InMemorySnapshotStore`
- **repository**: add generic `EventSourcedRepository<T>` integrating `EventStore`, interval-based `SnapshotStore`, and `EventBus`

### Tooling & Quality

- Add PHP 8.6 Docker & Docker Compose development environment
- Add PHPStan (`level: max` + `strict-rules`), Deptrac architecture verification, and PHPUnit 12 test suite
- Add C4 architecture model diagrams, Architecture Decision Records (ADRs), and automated GitHub Actions CI/Release workflows

## [2.2.0] - 2026-12-16

### Features

- **projection**: add Projections, Read Models and global EventStore stream replay (#3) (f4ed089)

## [2.1.0] - 2026-12-16

### Features

- **persistence**: add PDO EventStore, SnapshotStore and JSON serializer (#2) (0eb4e07)

