<?php

declare(strict_types=1);

namespace Trysac\LaravelQueueInsights;

use Illuminate\Contracts\Queue\Job;
use Illuminate\Queue\Events\JobExceptionOccurred;
use Illuminate\Queue\Events\JobFailed;
use Illuminate\Queue\Events\JobProcessed;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Queue\Events\JobTimedOut;
use Illuminate\Queue\Jobs\DatabaseJob;
use Illuminate\Queue\TimeoutExceededException;
use Illuminate\Support\Facades\Log;

/**
 * Records every attempt of a queue job and computes figures from the records.
 */
final class Insights
{
    private const int MESSAGE_LENGTH = 200;

    private const int NAME_LENGTH = 255;

    /**
     * @var \WeakMap<Job, float> start time of the attempts in progress
     */
    private \WeakMap $starts;

    /**
     * @var \Closure(): float
     */
    private readonly \Closure $clock;

    /**
     * Create a recorder that measures attempts with the given clock, or with the system clock.
     *
     * @param (callable(): float)|null $clock returns the current Unix time in seconds
     */
    public function __construct(?callable $clock = null)
    {
        $this->starts = new \WeakMap();
        $this->clock = $clock === null ? static fn(): float => microtime(true) : $clock(...);
    }

    /**
     * Notes the start of an attempt.
     */
    public function handleJobProcessing(JobProcessing $event): void
    {
        $this->starts[$event->job] = ($this->clock)();
    }

    /**
     * Records an attempt that ended without an exception; Laravel also raises this event for a job that released itself.
     */
    public function handleJobProcessed(JobProcessed $event): void
    {
        $status = $event->job->isReleased() ? JobRecord::RELEASED : JobRecord::PROCESSED;
        $this->record($event->job, $status, null, null);
    }

    /**
     * Records an attempt that threw; Laravel raises this event for every failing attempt, also when a retry follows.
     */
    public function handleJobExceptionOccurred(JobExceptionOccurred $event): void
    {
        $this->recordFailure($event->job, $event->exception);
    }

    /**
     * Records an attempt that failed for good.
     */
    public function handleJobFailed(JobFailed $event): void
    {
        $this->recordFailure($event->job, $event->exception);
    }

    /**
     * Records an attempt stopped by the timeout of the worker.
     */
    public function handleJobTimedOut(JobTimedOut $event): void
    {
        $this->record($event->job, JobRecord::FAILED, TimeoutExceededException::class, 'The attempt timed out.');
    }

    /**
     * Returns the nearest-rank percentiles of the duration of all recorded attempts, in milliseconds.
     *
     * @return array{p50: int|null, p95: int|null}
     */
    public function summary(): array
    {
        $count = JobRecord::query()->toBase()->count();

        return ['p50' => $this->durationAt(50, $count), 'p95' => $this->durationAt(95, $count)];
    }

    /**
     * Returns failed / (processed + failed) attempts, or null without any; released attempts do not count.
     */
    public function failureRate(): ?float
    {
        $failed = JobRecord::query()->toBase()->where('status', JobRecord::FAILED)->count();
        $total = $failed + JobRecord::query()->toBase()->where('status', JobRecord::PROCESSED)->count();

        return $total === 0 ? null : $failed / $total;
    }

    /**
     * Returns the failed attempts grouped by exception class and job class, largest group first.
     *
     * @return list<array{exception_class: string, job_class: string, count: int, label: string}>
     */
    public function failureGroups(): array
    {
        $rows = JobRecord::query()->toBase()
            ->where('status', JobRecord::FAILED)
            ->selectRaw('exception_class, job_class, COUNT(*) as failures')
            ->groupBy('exception_class', 'job_class')
            ->orderByDesc('failures')
            ->orderBy('exception_class')
            ->orderBy('job_class')
            ->get();
        $groups = [];
        foreach ($rows as $row) {
            $values = (array) $row;
            $exception = $this->text($values['exception_class'] ?? null);
            $job = $this->text($values['job_class'] ?? null);
            $count = $this->number($values['failures'] ?? null) ?? 0;
            $groups[] = [
                'exception_class' => $exception,
                'job_class' => $job,
                'count' => $count,
                'label' => sprintf('%s x%d in %s', $exception, $count, $job),
            ];
        }

        return $groups;
    }

    /**
     * Deletes the records older than the given days and returns how many were deleted.
     *
     * @throws \InvalidArgumentException when $days is negative
     */
    public function prune(int $days): int
    {
        if ($days < 0) {
            throw new \InvalidArgumentException('The number of days must not be negative.');
        }

        return JobRecord::query()->toBase()->where('created_at', '<', now()->subDays($days))->delete();
    }

    /**
     * Returns the slowest attempts, slowest first.
     *
     * @return list<array<string, mixed>>
     */
    public function slowest(int $limit = 10): array
    {
        return $this->top('duration_ms', $limit);
    }

    /**
     * Returns the attempts that waited longest in the queue, longest first; attempts with an unknown wait are left out.
     *
     * @return list<array<string, mixed>>
     */
    public function longestWaits(int $limit = 10): array
    {
        return $this->top('wait_ms', $limit);
    }

    /**
     * Returns one row per job class: distinct jobs, recorded attempts, retries (attempts after the first) and the
     * longest wait and duration.
     *
     * @return list<array{job_class: string, jobs: int, attempts: int, retries: int, max_wait_ms: int|null, max_duration_ms: int|null}>
     */
    public function jobCounts(): array
    {
        $rows = JobRecord::query()->toBase()
            ->selectRaw('job_class, COUNT(DISTINCT job_uuid) as jobs, COUNT(*) as attempts')
            ->selectRaw('SUM(CASE WHEN attempt > 1 THEN 1 ELSE 0 END) as retries')
            ->selectRaw('MAX(wait_ms) as max_wait_ms, MAX(duration_ms) as max_duration_ms')
            ->groupBy('job_class')
            ->orderByDesc('attempts')
            ->orderBy('job_class')
            ->get();
        $counts = [];
        foreach ($rows as $row) {
            $values = (array) $row;
            $counts[] = [
                'job_class' => $this->text($values['job_class'] ?? null),
                'jobs' => $this->number($values['jobs'] ?? null) ?? 0,
                'attempts' => $this->number($values['attempts'] ?? null) ?? 0,
                'retries' => $this->number($values['retries'] ?? null) ?? 0,
                'max_wait_ms' => $this->number($values['max_wait_ms'] ?? null),
                'max_duration_ms' => $this->number($values['max_duration_ms'] ?? null),
            ];
        }

        return $counts;
    }

    private function recordFailure(Job $job, \Throwable $exception): void
    {
        // get_debug_type() leaves out the NUL byte and the file path in the name of an anonymous class.
        $this->record($job, JobRecord::FAILED, get_debug_type($exception), $exception->getMessage());
    }

    /**
     * The first event that ends an attempt wins: Laravel raises JobFailed and JobExceptionOccurred for the last one.
     */
    private function record(Job $job, string $status, ?string $exceptionClass, ?string $message): void
    {
        $start = $this->starts[$job] ?? null;
        if ($start === null) {
            return;
        }
        unset($this->starts[$job]);

        try {
            $availableAt = $this->availableAt($job);
            $uuid = $this->text($job->uuid());
            JobRecord::query()->create([
                'job_uuid' => $this->cut($uuid !== '' ? $uuid : $this->text($job->getJobId()), self::NAME_LENGTH),
                'job_class' => $this->cut($job->resolveName(), self::NAME_LENGTH),
                'queue' => $this->cut($this->text($job->getQueue()), self::NAME_LENGTH),
                'attempt' => $job->attempts(),
                'status' => $status,
                'wait_ms' => $availableAt === null ? null : $this->milliseconds($availableAt, $start),
                'duration_ms' => $this->milliseconds($start, ($this->clock)()),
                'exception_class' => $exceptionClass === null ? null : $this->cut($exceptionClass, self::NAME_LENGTH),
                'exception_message' => $message === null ? null : $this->cut($message, self::MESSAGE_LENGTH),
            ]);
        } catch (\Throwable $error) {
            Log::warning('Failed to record queue job insight: ' . $error->getMessage());
        }
    }

    /**
     * Returns the Unix time at which a worker could take the attempt, or null when the driver does not tell.
     */
    private function availableAt(Job $job): ?int
    {
        if ($job instanceof DatabaseJob) {
            return $this->number($job->getJobRecord()->__get('available_at'));
        }
        if ($job->attempts() > 1) {
            return null;
        }
        $payload = $job->payload();
        $createdAt = $this->number($payload['createdAt'] ?? null);

        return $createdAt === null ? null : $createdAt + ($this->number($payload['delay'] ?? null) ?? 0);
    }

    private function milliseconds(float $from, float $to): int
    {
        return max(0, (int) round(($to - $from) * 1000));
    }

    private function durationAt(int $percent, int $count): ?int
    {
        if ($count === 0) {
            return null;
        }
        $rank = intdiv($percent * $count + 99, 100);

        return $this->number(
            JobRecord::query()->toBase()->orderBy('duration_ms')->offset($rank - 1)->limit(1)->value('duration_ms')
        );
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function top(string $column, int $limit): array
    {
        $records = JobRecord::query()->toBase()
            ->whereNotNull($column)
            ->orderByDesc($column)
            ->orderBy('id')
            ->limit($limit)
            ->get();
        $rows = [];
        foreach ($records as $record) {
            $values = [];
            foreach ((array) $record as $name => $value) {
                $values[(string) $name] = $value;
            }
            $rows[] = $values;
        }

        return $rows;
    }

    private function cut(string $text, int $length): string
    {
        return mb_substr(mb_scrub($text, 'UTF-8'), 0, $length, 'UTF-8');
    }

    private function text(mixed $value): string
    {
        return is_scalar($value) ? (string) $value : '';
    }

    private function number(mixed $value): ?int
    {
        return is_numeric($value) ? (int) $value : null;
    }
}
