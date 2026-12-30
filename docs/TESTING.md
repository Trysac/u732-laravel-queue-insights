# Testing

## Running

```sh
php vendor/bin/phpunit
php scripts/check.php
```

## Policy

- Tests exercise the public API and the queue event handlers. They assert returned values, thrown exception types and messages.
- Tests are deterministic: no network is used. Unit tests use a fake clock; the worker tests run the real `queue:work --once` on the database queue and only bound the times they read.
- The PHP example in `README.md` is executed by `InsightsTest::testReadmeExampleRuns`.
- The repository contains one PHPUnit suite: unit tests with a fake clock and integration tests with Orchestra Testbench.

## Tiers

The integration tests run Orchestra Testbench with the `database` queue driver on in-memory SQLite, the package migration and real `queue:work --once` runs. The unit tests use a fake clock, an in-memory SQLite database and `FakeJob`.

## Layout

Tests live in `tests/` in the namespace `Trysac\LaravelQueueInsights\Tests`.

- `tests/TestCase.php` — Orchestra Testbench setup with SQLite `:memory:`, the `database` queue connection and the package migrations.
- `tests/InsightsTest.php` — records duration, wait, attempt and status with a fake clock; retries per job; final failure recorded once; released attempts; timeouts; wait after delay; nearest-rank summary; failure rate; exception truncation and payload not stored; failure groups; pruning and negative days; recording failure warning; ignored end without start; README example.
- `tests/Integration/QueueWorkerTest.php` — real worker on the database queue: processed job, every attempt of one job, final failure once, released job, wait excluding delay, and a missing table not failing the job.
- `tests/QueueInsightsCommandTest.php` — `queue:insights --json` output with keys `jobs`, `failures` and `slowest`, empty lists without records, and table output.
- `tests/Support/FakeJob.php` — contract-only job used by unit tests.
- `tests/Support/TestJob.php` — queued job that fails a given number of times or releases itself on the first run.
