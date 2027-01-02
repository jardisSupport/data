# Jardis Data

![Build Status](https://github.com/jardisSupport/data/actions/workflows/ci.yml/badge.svg)
[![License: MIT](https://img.shields.io/badge/License-MIT-green.svg)](LICENSE.md)
[![PHP Version](https://img.shields.io/badge/PHP-%3E%3D8.2-777BB4.svg)](https://www.php.net/)
[![PHPStan Level](https://img.shields.io/badge/PHPStan-Level%208-brightgreen.svg)](phpstan.neon)
[![PSR-12](https://img.shields.io/badge/Code%20Style-PSR--12-blue.svg)](phpcs.xml)

> Part of **[Jardis](https://jardis.io)** — the Domain-Driven Design platform for PHP. You model your domain; Jardis generates the production-ready hexagonal code (DTOs, Command/Query handlers, repositories, persistence). This package is part of the open-source foundation that generated code runs on.

Three focused services for entity hydration and DTO mapping in PHP: **Hydration** transforms raw database rows into typed PHP objects — filling the entities and DTOs Jardis generates — with automatic change tracking. **FieldMapper** provides bidirectional array-key mapping between domain and database names. **Identity** generates unique identifiers (UUID v4/v5/v7, NanoID).

---

## Features

- **Two-Stage Hydration** — `hydrate()` for flat entities, `hydrateAggregate()` for nested aggregates with recursive object graphs; in `hydrateAggregate()` a relation delivered as `null` (property typed as a class, or array property with a resolvable element class) is set to `null` and stays out of the snapshot, like a missing key
- **Programmatic Apply** — `apply()` sets properties like `hydrate()` but preserves the snapshot — changes are detected by `getChanges()`
- **Snapshot Merge** — `mergeSnapshot()` is the counterpart of `apply()`: it merges column values into the snapshot only (filtered and type-cast as by `hydrate()`), property values and other snapshot columns stay — e.g. to record a read basis without overwriting the entity
- **Automatic Snapshots** — a snapshot is taken on every hydration call to establish the baseline for change detection. Snapshot keys are the original DB column names — used as source of truth for `toArray()`, `aggregateToArray()`, and `diff()`
- **Value-Based Detection** — `toArray()` and `diff()` automatically distinguish DB columns from relations by value type — no attributes required
- **Change Tracking** — field-level diff between current property values and the snapshot via `getChanges()`; in a `#[Column]` of type `decimal`/`numeric` the amount counts, not its spelling (`'5'` and `'5.00'` are no change)
- **Entity Cloning** — `clone()` for flat entity clone (DB columns), `cloneAggregate()` for deep clone including nested objects
- **Batch Loading** — `loadMultiple()` hydrates an array of database rows into an array of entities efficiently
- **Field Mapping** — `toColumns()` and `fromColumns()` rename array keys between domain and database names using an explicit map; `fromAggregate()` maps hierarchical arrays with per-entity mappings and filters unmapped keys
- **Identity Generation** — UUID v4 (random), v5 (deterministic), v7 (time-ordered with monotonic counter; within one PHP process a later UUID v7 is always greater, across all `Identity` objects), and NanoID (compact, URL-safe)
- **PHP Attributes** — `#[Table]`, `#[Column]`, `#[PrimaryKey]`, `#[Aggregate]` for entity metadata
- **TypeCaster** — automatic DB-to-PHP type conversion (int, bool, float, DateTime, DateTimeImmutable, BackedEnum); DateTime/DateTimeImmutable fall back to PHP's general date parser for anything beyond the three fixed formats, so TIMESTAMPTZ/ISO-8601 strings with offset and/or microseconds (e.g. `2026-08-28 12:34:56.123456+00`, `2026-08-28T12:34:56Z`) parse correctly instead of silently returning `null`
- **ProjectWire** — stateless handler for the opposite direction (PHP → JSON wire): `(new ProjectWire())($payload, $typeMap)` projects values per a type map (`'date'`, `'date-time'`, `'time'`, `'boolean'`, or a nested map for child arrays/lists). `'boolean'` turns the flat-row form of a boolean column (`1`/`0`, `'1'`/`'0'`, `true`/`false`) into a JSON boolean; `null` stays `null`, any other value becomes `null` (never silently `false`). Wire values are UTC: a `date-time` `DateTimeInterface` is converted to UTC before formatting (the caller's object is not modified; `date`/`time` objects keep their own wall clock), strings without offset are read as UTC, strings with offset are converted to UTC; `date-time` yields `Y-m-d\TH:i:s+00:00` (no sub-seconds). Zero-dates, empty and unparsable strings become `null`; a list under `'date'`, `'date-time'` or `'time'` is projected entry by entry; unmapped keys pass through unchanged

```php
$wire = (new ProjectWire())(
    ['name' => 'Jane', 'active' => 1, 'created_at' => '2024-01-15 14:30:45', 'items' => [['due' => '2024-02-01 00:00:00']]],
    ['active' => 'boolean', 'created_at' => 'date-time', 'items' => ['due' => 'date']]
);
// ['name' => 'Jane', 'active' => true, 'created_at' => '2024-01-15T14:30:45+00:00', 'items' => [['due' => '2024-02-01']]]
```

---

## Installation

```bash
composer require jardissupport/data
```

## Quick Start

```php
use JardisSupport\Data\Hydration;
use JardisSupport\Data\Identity;
use JardisSupport\Data\FieldMapper;

// --- Hydration ---
$hydration = new Hydration();

// Hydrate an entity from a database row
$user = new User();
$hydration->hydrate($user, [
    'id'         => 42,
    'first_name' => 'Jane',
    'last_name'  => 'Doe',
    'created_at' => '2024-06-01 10:00:00',
]);

// Apply programmatic changes (snapshot stays untouched)
$hydration->apply($user, ['first_name' => 'John']);

// Detect exactly what changed since hydration
$changes = $hydration->getChanges($user);
// ['first_name' => 'John']

// Merge a read basis into the snapshot only (properties stay)
$hydration->mergeSnapshot($user, ['last_name' => 'Smith']);
// $user->getLastName() is still 'Doe'; getChanges() now also reports ['last_name' => 'Doe']

// --- Identity ---
$identity = new Identity();

$id = $identity->generateUuid7();   // time-ordered, sortable (order holds across Identity objects within one PHP process)
$id = $identity->generateUuid4();   // random
$id = $identity->generateUuid5($namespace, 'customer:12345');  // deterministic
$id = $identity->generateNanoId();  // compact, URL-safe (21 chars)

// --- FieldMapper ---
$mapper = new FieldMapper();

$map = ['customerName' => 'name', 'orderNumber' => 'order_number'];
$columns = $mapper->toColumns(['customerName' => 'Müller'], $map);
// ['name' => 'Müller']
$fields = $mapper->fromColumns(['name' => 'Müller'], $map);
// ['customerName' => 'Müller']
```

## Write-only columns: skip null

A column that must never be overwritten with `null` — typically a password hash on update, where the
caller leaves the field empty to keep the stored value — is declared by the caller as a skip list.
The package does not know where the list comes from; it only skips `null` for the named entries.

```php
// Column names are matched after mapping; other keys (and other nulls) pass through unchanged.
$row = $mapper->toColumns(
    ['name' => 'Jane', 'passwordHash' => null],
    ['passwordHash' => 'password_hash'],
    ['password_hash'],
);
// ['name' => 'Jane']                  — password_hash is not written

// Same idea on the entity side: keys of $data, `null` is not written, the field stays untouched.
$hydration->apply($user, ['first_name' => 'John', 'password_hash' => null], ['password_hash']);
```

An empty list (the default) keeps the previous behaviour byte-for-byte.

## Partial writes: `Absent` is not written

A field the caller did not deliver is `JardisSupport\Contract\Data\Absent::Value`, distinct from a delivered `null`.
`toColumns()` omits every key with that value — with a map, with an empty map, and with a skip list.
`null` stays in the result (it clears a nullable column) unless its column is in the skip list.
The check covers the top level only; `Absent` inside a nested array is not looked at.

```php
use JardisSupport\Contract\Data\Absent;

$row = $mapper->toColumns(
    ['name' => 'Jane', 'phone' => null, 'nickname' => Absent::Value],
    [],
);
// ['name' => 'Jane', 'phone' => null]  — nickname is not written, phone is set to NULL
```

`Hydration::apply()` never writes `Absent` either, so the output of `toColumns()` goes straight into it:
an absent key leaves the property untouched.

## Interfaces

All three services implement port interfaces from `jardissupport/contracts`:

| Service | Interface | Purpose |
|---------|-----------|---------|
| `Hydration` | `JardisSupport\Contract\Data\HydrationInterface` | Entity hydration, snapshots, change tracking |
| `Identity` | `JardisSupport\Contract\Data\IdentityInterface` | UUID v4/v5/v7, NanoID generation |
| `FieldMapper` | `JardisSupport\Contract\Data\FieldMapperInterface` | Bidirectional array-key mapping |

## Documentation

Full documentation, guides, and API reference:

**[docs.jardis.io/en/support/data](https://docs.jardis.io/en/support/data)**

## License

This package is licensed under the [MIT License](LICENSE.md).

---

**[Jardis](https://jardis.io)** · [Documentation](https://docs.jardis.io) · [Headgent](https://headgent.com)

<!-- BEGIN jardis/dev-skills README block — do not edit by hand -->
## AI-Assisted Development

This package ships with a skill for Claude Code, Cursor, Continue, and Aider. Install it in your consuming project:

```bash
composer require --dev jardis/dev-skills
```

More details: <https://docs.jardis.io/en/skills>
<!-- END jardis/dev-skills README block -->
