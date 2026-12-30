# Architecture

## Overview

`laravel-queue-insights` records queue job metrics by listening to Laravel queue events. It stores compact records in a database table and provides methods for summaries, failure grouping, pruning, and a CLI command.

## Components

### `Insights`

The main service. `JobProcessing` notes the start of an attempt. The first of `JobProcessed`, `JobFailed`,
`JobExceptionOccurred` and `JobTimedOut` that follows writes one `JobRecord`; later events of the same attempt are
ignored, because Laravel raises both `JobFailed` and `JobExceptionOccurred` for the last failing attempt.

### `JobRecord`

Eloquent model for the `queue_insights_jobs` table. Columns: `job_uuid`, `job_class`, `queue`, `attempt`, `status`,
`wait_ms` (null when unknown), `duration_ms`, `exception_class`, `exception_message` (cut to 200 characters), and
timestamps.

### `QueueInsightsServiceProvider`

Registers the `Insights` singleton, loads the package migration, registers the `queue:insights` command, and wires the event listeners.

### `QueueInsightsCommand`

Artisan command that outputs job counts, failure groups, and slowest jobs, either as a table or JSON (`--json`).

## Design Decisions

- **One row per attempt**: a retried job has several rows with the same `job_uuid`. The database queue gives a released
  job a new ID, so the ID cannot join the attempts; it is used only when the payload has no UUID.
- **Waiting time**: the database queue tells when each attempt became available. For other drivers it is the `createdAt`
  of the payload plus its `delay`, which holds only for the first attempt.
- **Nearest-rank percentiles**: `summary()` returns the value at rank `ceil(p * n / 100)`, read with one ordered query.
- **In-memory start tracking**: start times live in a `WeakMap` keyed by the job object, so an attempt that never ends
  leaves nothing behind.
- **Resilient recording**: everything between the event and the row is inside one try-catch; a failure logs one warning
  and does not affect the job.
- **No payload storage**: only `uuid`, `createdAt` and `delay` are read from the payload, and only the UUID is stored.

## Testing

Unit tests use fake clocks and an in-memory SQLite database. Integration tests run Orchestra Testbench with the database queue driver and real `queue:work --once`.
