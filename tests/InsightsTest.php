<?php

declare(strict_types=1);

namespace Trysac\LaravelQueueInsights\Tests;

use Illuminate\Log\Events\MessageLogged;
use Illuminate\Queue\Events\JobExceptionOccurred;
use Illuminate\Queue\Events\JobFailed;
use Illuminate\Queue\Events\JobProcessed;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Queue\Events\JobTimedOut;
use Illuminate\Queue\TimeoutExceededException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use Trysac\LaravelQueueInsights\Insights;
use Trysac\LaravelQueueInsights\JobRecord;
use Trysac\LaravelQueueInsights\Tests\Support\FakeJob;

final class InsightsTest extends TestCase
{
    private const int CREATED_AT = 1_700_000_000;

    private float $time = self::CREATED_AT;

    private Insights $insights;

    protected function setUp(): void
    {
        parent::setUp();
        $this->insights = new Insights(fn(): float => $this->time);
    }

    public function testRecordsDurationWaitAttemptAndStatusWithFakeClock(): void
    {
        $this->time = self::CREATED_AT + 0.8;
        $this->run120(new FakeJob(queue: 'mail', jobClass: 'SendMail', payload: ['createdAt' => self::CREATED_AT]));

        $record = JobRecord::query()->sole();
        self::assertSame('SendMail', $record->job_class);
        self::assertSame('mail', $record->queue);
        self::assertSame(120, $record->duration_ms);
        self::assertSame(800, $record->wait_ms);
        self::assertSame(1, $record->attempt);
        self::assertSame('processed', $record->status);
        self::assertNull($record->exception_class);
        self::assertSame('job-1', $record->job_uuid);
    }

    public function testRetriesAreCountedPerJob(): void
    {
        // retries are counted per job
        foreach ([1, 2] as $attempt) {
            $job = new FakeJob(jobId: 'id-' . $attempt, attempts: $attempt, payload: ['uuid' => 'one']);
            $this->insights->handleJobProcessing(new JobProcessing('fake', $job));
            $this->insights->handleJobExceptionOccurred(new JobExceptionOccurred('fake', $job, new \RuntimeException('no')));
        }
        $this->run120(new FakeJob(jobId: 'id-3', attempts: 3, payload: ['uuid' => 'one']));
        $this->run120(new FakeJob(jobId: 'id-4', payload: ['uuid' => 'two']));

        self::assertSame(
            ['failed', 'failed', 'processed', 'processed'],
            JobRecord::query()->toBase()->orderBy('id')->pluck('status')->all()
        );
        self::assertSame(
            [[
                'job_class' => 'App\\Jobs\\TestJob',
                'jobs' => 2,
                'attempts' => 4,
                'retries' => 2,
                'max_wait_ms' => null,
                'max_duration_ms' => 120,
            ]],
            $this->insights->jobCounts()
        );
    }

    public function testRecordsTheLastFailureOnce(): void
    {
        $job = new FakeJob();
        $error = new \RuntimeException('no');
        $this->insights->handleJobProcessing(new JobProcessing('fake', $job));
        $this->insights->handleJobFailed(new JobFailed('fake', $job, $error));
        $this->insights->handleJobExceptionOccurred(new JobExceptionOccurred('fake', $job, $error));

        self::assertSame('failed', JobRecord::query()->sole()->status);
    }

    public function testRecordsAReleasedAttemptOutsideTheFailureRate(): void
    {
        $this->run120(new FakeJob(released: true));
        self::assertSame('released', JobRecord::query()->sole()->status);
        self::assertNull($this->insights->failureRate());
    }

    public function testRecordsATimeoutAsAFailure(): void
    {
        $job = new FakeJob();
        $this->insights->handleJobProcessing(new JobProcessing('fake', $job));
        $this->time += 60;
        $this->insights->handleJobTimedOut(new JobTimedOut('fake', $job));

        $record = JobRecord::query()->sole();
        self::assertSame('failed', $record->status);
        self::assertSame(TimeoutExceededException::class, $record->exception_class);
        self::assertSame(60_000, $record->duration_ms);
    }

    public function testWaitCountsFromTheEndOfTheDelay(): void
    {
        $this->time = self::CREATED_AT + 32;
        $this->run120(new FakeJob(jobClass: 'Delayed', payload: ['createdAt' => self::CREATED_AT, 'delay' => 30]));
        $this->time = self::CREATED_AT - 5;
        $this->run120(new FakeJob(jobClass: 'ClockSkew', payload: ['createdAt' => self::CREATED_AT]));
        $this->run120(new FakeJob(jobClass: 'Retry', attempts: 2, payload: ['createdAt' => self::CREATED_AT]));

        self::assertSame(
            ['Delayed' => 2000, 'ClockSkew' => 0, 'Retry' => null],
            JobRecord::query()->toBase()->orderBy('id')->pluck('wait_ms', 'job_class')->all()
        );
        self::assertSame(['Delayed', 'ClockSkew'], array_column($this->insights->longestWaits(), 'job_class'));
        self::assertSame(['Delayed'], array_column($this->insights->longestWaits(1), 'job_class'));
    }

    public function testSummaryUsesNearestRank(): void
    {
        self::assertSame(['p50' => null, 'p95' => null], $this->insights->summary());

        foreach ([100, 20, 40, 10, 30] as $duration) {
            $this->store(['duration_ms' => $duration]);
        }

        self::assertSame(['p50' => 30, 'p95' => 100], $this->insights->summary());
        self::assertSame([100, 40], array_column($this->insights->slowest(2), 'duration_ms'));
    }

    public function testFailureRateReturnsNullWhenNoJobs(): void
    {
        self::assertNull($this->insights->failureRate());
    }

    public function testFailureRateComputesCorrectly(): void
    {
        foreach (range(1, 10) as $number) {
            $this->store(['status' => $number <= 2 ? 'failed' : 'processed']);
        }

        self::assertSame(0.2, $this->insights->failureRate());
    }

    public function testExceptionStoredTruncatedAndPayloadNotStored(): void
    {
        $job = new FakeJob(payload: ['uuid' => 'one', 'data' => ['password' => 'secret-token']]);
        $this->insights->handleJobProcessing(new JobProcessing('fake', $job));
        $message = "\xff" . str_repeat("\u{f1}", 300);
        $this->insights->handleJobFailed(new JobFailed('fake', $job, new \RuntimeException($message)));

        $record = JobRecord::query()->sole();
        self::assertSame(\RuntimeException::class, $record->exception_class);
        self::assertSame('?' . str_repeat("\u{f1}", 199), $record->exception_message);
        $stored = json_encode(DB::table('queue_insights_jobs')->get(), JSON_THROW_ON_ERROR);
        self::assertStringNotContainsString('secret-token', $stored);
    }

    public function testFailureGroupsByExceptionAndJobClass(): void
    {
        $this->store(['status' => 'failed', 'exception_class' => 'LogicException', 'job_class' => 'SendMail']);
        foreach (range(1, 3) as $ignored) {
            $this->store(['status' => 'failed', 'exception_class' => 'RuntimeException', 'job_class' => 'SendMail']);
        }
        $this->store([]);

        $groups = $this->insights->failureGroups();
        self::assertSame(
            ['RuntimeException x3 in SendMail', 'LogicException x1 in SendMail'],
            array_column($groups, 'label')
        );
        self::assertSame([3, 1], array_column($groups, 'count'));
    }

    public function testPruneDeletesOldRecordsOnly(): void
    {
        // prune deletes old records only
        $now = Carbon::parse('2026-01-31 12:00:00');
        $this->travelTo($now);
        foreach ([31, 32, 40, 50, 30, 29, 0] as $days) {
            $this->store(['created_at' => $now->copy()->subDays($days), 'attempt' => $days]);
        }

        self::assertSame(4, $this->insights->prune(days: 30));
        self::assertSame([30, 29, 0], JobRecord::query()->toBase()->orderBy('id')->pluck('attempt')->all());
    }

    public function testPruneRejectsNegativeDays(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->insights->prune(-1);
    }

    public function testFailureWhileRecordingLogsOneWarning(): void
    {
        Schema::drop('queue_insights_jobs');
        $warnings = [];
        Event::listen(MessageLogged::class, static function (MessageLogged $entry) use (&$warnings): void {
            $warnings[] = [$entry->level, substr($entry->message, 0, 36)];
        });

        $this->run120(new FakeJob());

        self::assertSame([['warning', 'Failed to record queue job insight: ']], $warnings);
    }

    public function testIgnoresAnEndWithoutAStart(): void
    {
        $this->insights->handleJobProcessed(new JobProcessed('fake', new FakeJob()));

        self::assertSame(0, JobRecord::query()->toBase()->count());
    }

    public function testReadmeExampleRuns(): void
    {
        $this->store(['duration_ms' => 30]);
        $this->store([
            'status' => 'failed',
            'exception_class' => 'RuntimeException',
            'job_class' => 'SendMail',
            'wait_ms' => 900,
            'created_at' => now()->subDays(31),
        ]);
        $readme = (string) file_get_contents(dirname(__DIR__) . '/README.md');
        self::assertSame(1, preg_match('/^```php\n(use Trysac.*?)^```$/ms', str_replace("\r\n", "\n", $readme), $match));
        $file = (string) tempnam(sys_get_temp_dir(), 'readme');
        file_put_contents($file, "<?php\n" . $match[1] . "\nreturn get_defined_vars();\n");

        try {
            $result = require $file;
        } finally {
            unlink($file);
        }

        self::assertIsArray($result);
        self::assertSame(['p50' => 5, 'p95' => 30], $result['summary'] ?? null);
        self::assertSame(0.5, $result['failureRate'] ?? null);
        self::assertSame('RuntimeException x1 in SendMail', $result['label'] ?? null);
        self::assertSame(1, $result['deleted'] ?? null);
    }

    private function run120(FakeJob $job): void
    {
        $this->insights->handleJobProcessing(new JobProcessing('fake', $job));
        $this->time += 0.12;
        $this->insights->handleJobProcessed(new JobProcessed('fake', $job));
    }

    /**
     * @param array<string, mixed> $values
     */
    private function store(array $values): void
    {
        JobRecord::query()->create($values + [
            'job_uuid' => 'uuid',
            'job_class' => 'Other',
            'queue' => 'default',
            'attempt' => 1,
            'status' => 'processed',
            'wait_ms' => 10,
            'duration_ms' => 5,
        ]);
    }
}
