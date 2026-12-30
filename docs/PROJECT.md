# Project record

## Objective

Records the result, duration, waiting time and retries of Laravel queue jobs and answers which ones fail or wait the most.

## Scope

- In scope: recording one row per queue job attempt in `queue_insights_jobs` from the Laravel queue events `JobProcessing`, `JobProcessed`, `JobExceptionOccurred`, `JobFailed` and `JobTimedOut`.
- In scope: the `Insights` methods `summary()`, `failureRate()`, `failureGroups()`, `slowest()`, `longestWaits()`, `jobCounts()` and `prune()`.
- In scope: registering the package migration, the service provider and the Artisan command `queue:insights` with its `--json` option.
- In scope: storing the job UUID, class, queue, attempt number, status, wait and duration in milliseconds, exception class and the first 200 characters of the exception message.
- Out of scope: a web panel.
- Out of scope: email or other alerts.
- Out of scope: replacing Horizon.
- Out of scope: storing the job payload or arbitrary job data.

## Timeline

| Date | Event                                                 |
| ---- | ----------------------------------------------------- |
| 2026 | Repository created from the factory utility template. |

## Effort metrics

Measured values only; a value that has not been measured stays "pending measurement".

| Metric                  | Value               |
| ----------------------- | ------------------- |
| Tokens (input / output) | 2805227 / 112704    |
| Hours (human)           | pending measurement |
| Cost (USD)              | 0.1967              |
