# 1. Build Event Sourcing on Top of `proton-labs/proton`

Date: 2026-12-16

## Status

Accepted

## Context

Event Sourcing requires domain event contracts, aggregate event recording, and an event bus for publishing committed events to read-model projectors. Duplicating these contracts inside `neutron` would fragment the `proton-labs` ecosystem.

## Decision

1. Require `proton-labs/proton: ^2.0` as the sole runtime dependency of `proton-labs/neutron`.
2. Extend `Proton\Domain\AggregateRoot` in `Neutron\Domain\EventSourcedAggregateRoot`, adding `playhead` tracking, `replay()`, and `reconstituteFromHistory()`.
3. Integrate `Proton\Event\EventBus` directly into `EventSourcedRepository<T>` so events are published immediately after being durably appended to `EventStore`.

## Consequences

- **Positive**: Seamless interoperability between CQRS handlers in `proton` and event-sourced persistence in `neutron`.
- **Negative**: `neutron` follows major version releases of `proton`.
