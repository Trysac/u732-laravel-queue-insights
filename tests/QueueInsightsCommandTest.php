<?php

declare(strict_types=1);

namespace Trysac\LaravelQueueInsights\Tests;

use Illuminate\Support\Facades\Artisan;
use Trysac\LaravelQueueInsights\JobRecord;

final class QueueInsightsCommandTest extends TestCase
{
    public function testCommandOutputsJsonWithRequiredKeys(): void
    {
        // the JSON output is printed by queue:insights --json
        $this->storeFailure();

        self::assertSame(0, Artisan::call('queue:insights', ['--json' => true]));
        $output = json_decode(Artisan::output(), true, 512, JSON_THROW_ON_ERROR);

        self::assertIsArray($output);
        self::assertSame(['jobs', 'failures', 'slowest'], array_keys($output));
        ['jobs' => $jobs, 'failures' => $failures, 'slowest' => $slowest] = $output + ['jobs' => null, 'failures' => null, 'slowest' => null];
        self::assertSame(
            [[
                'job_class' => 'App\\Jobs\\SendMail',
                'jobs' => 1,
                'attempts' => 1,
                'retries' => 0,
                'max_wait_ms' => 800,
                'max_duration_ms' => 120,
            ]],
            $jobs
        );
        self::assertSame(
            [[
                'exception_class' => 'RuntimeException',
                'job_class' => 'App\\Jobs\\SendMail',
                'count' => 1,
                'label' => 'RuntimeException x1 in App\\Jobs\\SendMail',
            ]],
            $failures
        );
        self::assertIsArray($slowest);
        self::assertSame([120], array_column($slowest, 'duration_ms'));
    }

    public function testCommandOutputsEmptyListsWithoutRecords(): void
    {
        self::assertSame(0, Artisan::call('queue:insights', ['--json' => true]));
        self::assertSame(
            ['jobs' => [], 'failures' => [], 'slowest' => []],
            json_decode(Artisan::output(), true, 512, JSON_THROW_ON_ERROR)
        );
    }

    public function testCommandPrintsTables(): void
    {
        $this->storeFailure();

        self::assertSame(0, Artisan::call('queue:insights'));
        $output = Artisan::output();
        self::assertStringContainsString('RuntimeException x1 in App\\Jobs\\SendMail', $output);
        self::assertStringContainsString('Longest wait (ms)', $output);
        self::assertStringContainsString('800', $output);
    }

    private function storeFailure(): void
    {
        JobRecord::query()->create([
            'job_uuid' => 'one',
            'job_class' => 'App\\Jobs\\SendMail',
            'queue' => 'default',
            'attempt' => 1,
            'status' => 'failed',
            'wait_ms' => 800,
            'duration_ms' => 120,
            'exception_class' => 'RuntimeException',
            'exception_message' => 'no',
        ]);
    }
}
