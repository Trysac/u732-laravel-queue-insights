# Record queue metrics via event listeners and Eloquent

Status: accepted (generated, pending human review)

## Context

The package must answer which queue jobs fail or wait the most. We need to capture per-attempt metrics without interfering with job execution.

## Decision

Use Laravel queue events (`JobProcessing`, `JobProcessed`, `JobFailed`) to compute wait/duration and persist a `JobRecord` model. Keep start times in memory keyed by job ID and attempt. Use nearest-rank for percentile summary. Make recording failure non-fatal.

## Consequences

Per-attempt granularity is achieved. Start times are not shared across workers, which is acceptable for single-worker scenarios. Recording failures only log warnings, so jobs always complete.
