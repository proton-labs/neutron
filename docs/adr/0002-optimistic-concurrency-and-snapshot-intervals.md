# 2. Optimistic Concurrency via Playhead and Interval Snapshots

Date: 2026-12-16

## Status

Accepted

## Context

Concurrent command execution against the same aggregate stream can lead to lost updates if conflicting writes are appended blindly. Additionally, aggregates with long event streams suffer performance degradation when replayed from event 0 on every load.

## Decision

1. Enforce optimistic concurrency in `EventStore::append()` via an optional `?int $expectedPlayhead` parameter, throwing `ConcurrencyException` when the stream's actual playhead diverges.
2. Support configurable interval snapshots (`$snapshotInterval`) in `EventSourcedRepository<T>`, restoring aggregate state from `SnapshotStore` and replaying only delta events (`fromPlayhead: $snapshot->playhead + 1`).
3. Clone aggregate instances inside `InMemorySnapshotStore` to mirror serialized storage isolation and prevent in-memory reference mutation.

## Consequences

- **Positive**: Race conditions are caught deterministically before corrupting event streams.
- **Positive**: Long-lived aggregates load in bounded time via snapshots + delta replay.
