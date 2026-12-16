# C4 Architecture Model — Neutron

This document describes the architecture of **proton-labs/neutron** using the **C4 Model** (Levels 1–3).

---

## Level 1: System Context

```mermaid
flowchart TD
    dev["<b>Application Developer</b><br/><i>[Person]</i><br/>Builds Event-Sourced applications in PHP 8.6+"]
    app["<b>Consumer Application</b><br/><i>[Software System]</i><br/>Aggregates, Command Handlers & SQL/InMemory Persistence"]
    neutron["<b>proton-labs/neutron</b><br/><i>[Software System]</i><br/>Event Sourcing, PDO/InMemory Event Store & Snapshots"]
    proton["<b>proton-labs/proton</b><br/><i>[Core Dependency]</i><br/>CQRS contracts, AggregateRoot & EventBus"]

    dev -->|Develops| app
    app -->|Persists & loads aggregates| neutron
    app -->|Dispatches commands & events| proton
    neutron -->|Extends & publishes| proton

    classDef person fill:#08427b,stroke:#052e56,color:#ffffff
    classDef system fill:#1168bd,stroke:#0b4884,color:#ffffff
    classDef ext fill:#2b7a78,stroke:#17252a,color:#ffffff

    class dev person
    class app,neutron system
    class proton ext
```

---

## Level 2: Ecosystem & Package Containers

```mermaid
flowchart TD
    neutron_pkg["<b>Neutron Runtime Library</b><br/><i>[Container: PHP 8.6+]</i><br/>src/ — EventSourcedAggregateRoot, PDO/InMemory Stores, Serialization & Repository"]
    proton_pkg["<b>Proton CQRS Core</b><br/><i>[Container: PHP 8.6+]</i><br/>vendor/proton-labs/proton — AggregateRoot, DomainEvent & EventBus"]
    db["<b>Relational Database</b><br/><i>[External Container: SQLite / PostgreSQL / MySQL]</i><br/>neutron_events & neutron_snapshots tables"]
    ci["<b>Quality & Release Pipeline</b><br/><i>[Container: Docker / GitHub Actions]</i><br/>PHPStan (max), Deptrac, PHPUnit 12 & tag releases"]

    neutron_pkg -->|Requires ^2.0| proton_pkg
    neutron_pkg -->|Persists via PDO| db
    ci -->|Validates| neutron_pkg

    classDef container fill:#438dd5,stroke:#2e6295,color:#ffffff
    classDef db fill:#666666,stroke:#444444,color:#ffffff
    class neutron_pkg,proton_pkg,ci container
    class db db
```

---

## Level 3: Component Diagram (Internal Layers)

Maps directly to the layers inside `src/` enforced by **`deptrac.yaml`**.

```mermaid
flowchart TD
    subgraph neutron_src ["Neutron Core (src/) — Deptrac Enforced Layers"]
        direction TB

        repo["<b>Repository Layer</b><br/><i>[Neutron\Repository]</i><br/>EventSourcedRepository&lt;T&gt;, AggregateNotFoundException"]

        subgraph mid ["Persistence & State"]
            direction LR
            snapshot["<b>Snapshot Layer</b><br/><i>[Neutron\Snapshot]</i><br/>Snapshot, SnapshotStore, InMemorySnapshotStore, PdoSnapshotStore"]
            store["<b>EventStore Layer</b><br/><i>[Neutron\EventStore]</i><br/>EventStore, ConcurrencyException, InMemoryEventStore, PdoEventStore"]
        end

        subgraph bottom ["Domain, Serialization & Core"]
            direction LR
            domain["<b>Domain Layer</b><br/><i>[Neutron\Domain]</i><br/>EventSourcedAggregateRoot"]
            serialization["<b>Serialization Layer</b><br/><i>[Neutron\Serialization]</i><br/>EventSerializer, JsonEventSerializer"]
            proton_ext["<b>Proton Core</b><br/><i>[Proton\*]</i><br/>AggregateRoot, DomainEvent, EventBus"]
        end

        repo -->|Appends & loads| store
        repo -->|Saves & loads| snapshot
        repo -->|Reconstitutes| domain
        repo -->|Publishes events| proton_ext
        snapshot -->|Clones| domain
        store -->|Serializes via| serialization
        store -->|Stores| proton_ext
        serialization -->|Maps| proton_ext
        domain -->|Extends| proton_ext
    end

    classDef component fill:#85bbf0,stroke:#5d82a8,color:#000000
    classDef external fill:#b8e0d2,stroke:#5d82a8,color:#000000
    class repo,snapshot,store,domain,serialization component
    class proton_ext external
```
