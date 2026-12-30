<?php

declare(strict_types=1);

namespace Trysac\LaravelQueueInsights\Tests\Support;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Fails the given number of times and then works.
 */
final class TestJob implements ShouldQueue
{
    use Queueable;

    public static int $runs = 0;

    public function __construct(private readonly int $failures = 0, private readonly bool $releaseFirst = false) {}

    public function handle(): void
    {
        ++self::$runs;
        if ($this->releaseFirst && self::$runs === 1) {
            $this->release();

            return;
        }
        if (self::$runs <= $this->failures) {
            throw new \RuntimeException('Run ' . self::$runs . ' failed');
        }
    }
}
