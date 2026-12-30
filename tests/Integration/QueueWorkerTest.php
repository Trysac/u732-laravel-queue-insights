<?php

declare(strict_types=1);

namespace Trysac\LaravelQueueInsights\Tests\Integration;

use Illuminate\Contracts\Config\Repository;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use Trysac\LaravelQueueInsights\Insights;
use Trysac\LaravelQueueInsights\JobRecord;
use Trysac\LaravelQueueInsights\Tests\Support\TestJob;
use Trysac\LaravelQueueInsights\Tests\TestCase;

/**
 * Runs the real worker on the database queue.
 */
final class QueueWorkerTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        TestJob::$runs = 0;
        Schema::create('jobs', static function (Blueprint $table): void {
            $table->id();
            $table->string('queue')->index();
            $table->longText('payload');
            $table->unsignedTinyInteger('attempts');
            $table->unsignedInteger('reserved_at')->nullable();
            $table->unsignedInteger('available_at');
            $table->unsignedInteger('created_at');
        });
    }

    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);
        $app->make(Repository::class)->set('queue.failed.driver', 'null');
        $app->make(Repository::class)->set('cache.default', 'array');
        $app->make(Repository::class)->set('logging.default', 'null');
    }

    public function testRecordsAProcessedJob(): void
    {
        dispatch(new TestJob());
        $this->work();

        $record = JobRecord::query()->sole();
        self::assertSame(TestJob::class, $record->job_class);
        self::assertSame('default', $record->queue);
        self::assertSame('processed', $record->status);
        self::assertSame(1, $record->attempt);
        self::assertNotNull($record->wait_ms);
        self::assertLessThan(10_000, $record->wait_ms);
        self::assertSame(36, strlen($record->job_uuid));
    }

    public function testRecordsEveryAttemptOfOneJob(): void
    {
        dispatch(new TestJob(failures: 2));
        $this->work(3);

        self::assertSame(
            ['failed', 'failed', 'processed'],
            JobRecord::query()->toBase()->orderBy('attempt')->pluck('status')->all()
        );
        $counts = $this->app?->make(Insights::class)->jobCounts() ?? [];
        self::assertSame([1], array_column($counts, 'jobs'));
        self::assertSame([3], array_column($counts, 'attempts'));
        self::assertSame([2], array_column($counts, 'retries'));
    }

    public function testRecordsTheFinalFailureOnce(): void
    {
        dispatch(new TestJob(failures: 9));
        $this->work(3);

        self::assertSame([1, 2, 3], JobRecord::query()->toBase()->orderBy('attempt')->pluck('attempt')->all());
        self::assertSame(['failed'], JobRecord::query()->toBase()->distinct()->pluck('status')->all());
        self::assertSame(0, DB::table('jobs')->count());
    }

    public function testRecordsAJobThatReleasedItself(): void
    {
        dispatch(new TestJob(releaseFirst: true));
        $this->work(2);

        self::assertSame(
            ['released', 'processed'],
            JobRecord::query()->toBase()->orderBy('attempt')->pluck('status')->all()
        );
    }

    public function testWaitDoesNotIncludeTheDelay(): void
    {
        dispatch(new TestJob()->delay(3600));
        $this->work();
        self::assertSame(0, JobRecord::query()->toBase()->count());

        $this->travel(3600)->seconds();
        DB::table('jobs')->update(['available_at' => time() - 5]);
        $this->work();

        $wait = JobRecord::query()->sole()->wait_ms;
        self::assertNotNull($wait);
        self::assertGreaterThanOrEqual(5000, $wait);
        self::assertLessThan(60_000, $wait);
    }

    public function testAMissingTableDoesNotFailTheJob(): void
    {
        Schema::drop('queue_insights_jobs');
        $levels = [];
        Event::listen(MessageLogged::class, static function (MessageLogged $event) use (&$levels): void {
            $levels[] = $event->level;
        });
        dispatch(new TestJob());
        $this->work();

        self::assertSame(1, TestJob::$runs);
        self::assertSame(0, DB::table('jobs')->count());
        self::assertSame(['warning'], $levels);
    }

    private function work(int $times = 1): void
    {
        // runs the real worker with queue:work --once
        for ($run = 0; $run < $times; ++$run) {
            Artisan::call('queue:work', ['--once' => true, '--tries' => 3, '--sleep' => 0]);
        }
    }
}
