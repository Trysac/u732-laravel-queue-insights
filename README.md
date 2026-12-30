# laravel-queue-insights

[![CI](https://github.com/Trysac/u732-laravel-queue-insights/actions/workflows/ci.yml/badge.svg)](https://github.com/Trysac/u732-laravel-queue-insights/actions/workflows/ci.yml)

Record the result, duration, waiting time and retries of Laravel queue jobs and answer which ones fail or wait the most.

## Installation

This package is not published on Packagist. Add the repository, then require the package:

```bash
composer config repositories.laravel-queue-insights vcs https://github.com/Trysac/u732-laravel-queue-insights
composer require trysac/u732-laravel-queue-insights:dev-main
```

The package is not discovered automatically. Add its provider to `bootstrap/providers.php`:

```php
return [
    App\Providers\AppServiceProvider::class,
    Trysac\LaravelQueueInsights\QueueInsightsServiceProvider::class,
];
```

Then create the table:

```bash
php artisan migrate
```

## Usage

Once the provider is registered, every attempt of a queued job adds one row to the `queue_insights_jobs` table: job
UUID, class, queue, attempt number, waiting time, duration, status and, for a failure, the exception class and the
first 200 characters of its message. Waiting time is stored in milliseconds when the queue driver reports when the
attempt became available, and is `null` otherwise.

| Status | Meaning |
|--------|---------|
| `processed` | The attempt ended without an exception and was not released. |
| `failed` | The attempt threw, failed itself or ran into the timeout. A retry may follow. |
| `released` | The job put itself back into the queue for another try. |

```php
use Trysac\LaravelQueueInsights\Insights;

$insights = app(Insights::class);
$summary = $insights->summary();
$failureRate = $insights->failureRate();
$label = $insights->failureGroups()[0]['label'] ?? null;
$jobs = $insights->jobCounts();
$slowest = $insights->slowest(5);
$deleted = $insights->prune(days: 30);
```

Public API:

- `summary(): array{p50: int|null, p95: int|null}` returns the nearest-rank percentiles of `duration_ms` over all recorded attempts. With no records both values are `null`. The percentile is always a recorded duration, never an interpolation.
- `failureRate(): ?float` returns `failed / (processed + failed)` over recorded attempts, or `null` when no processed or failed attempt exists. `released` attempts are excluded.
- `failureGroups(): list<array{exception_class: string, job_class: string, count: int, label: string}>` groups failed attempts by exception class and job class, largest group first. `label` has the form `RuntimeException x3 in SendMail`.
- `jobCounts(): list<array{job_class: string, jobs: int, attempts: int, retries: int, max_wait_ms: int|null, max_duration_ms: int|null}>` returns one row per job class; `jobs` counts distinct job UUIDs, `retries` counts attempts after the first.
- `slowest(int $limit = 10): list<array<string, mixed>>` returns attempts ordered by `duration_ms` descending.
- `longestWaits(int $limit = 10): list<array<string, mixed>>` returns attempts ordered by `wait_ms` descending and leaves out attempts whose wait is `null`.
- `prune(int $days): int` deletes records with `created_at` older than `$days` days and returns the number deleted. It throws `InvalidArgumentException` when `$days` is negative.

The same figures on the console, as tables or as JSON with the keys `jobs`, `failures` and `slowest`:

```bash
php artisan queue:insights
php artisan queue:insights --json
```

## How to verify

Run all quality gates:

```bash
php scripts/check.php
```

Run tests only:

```bash
php vendor/bin/phpunit
```

## Notes

- The waiting time runs from the moment the attempt became available, after any delay, to its start. Laravel stores that moment in whole seconds, so the waiting time can be up to one second too long.
- Only the database queue tells when a retry became available. With other drivers `wait_ms` is `null` from the second attempt on.
- The first end event for an attempt wins: `JobFailed` and `JobExceptionOccurred` can both fire for the same final attempt, and only one row is written.
- The integration tests cover the database queue on SQLite. Redis and SQS were not tested.
- An attempt whose worker is killed from outside leaves no row.
- The payload is never stored. An exception message is stored up to 200 characters after invalid UTF-8 is replaced: keep secrets out of messages.
- When a row cannot be written, for example because the table is missing, the package logs one warning (`Failed to record queue job insight: ...`) and the job goes on.
- The package has no web panel, sends no alerts and does not replace Horizon.
- See [docs/SECURITY.md](docs/SECURITY.md) for the threat model and limits.
