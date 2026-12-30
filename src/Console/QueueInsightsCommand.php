<?php

declare(strict_types=1);

namespace Trysac\LaravelQueueInsights\Console;

use Illuminate\Console\Command;
use Trysac\LaravelQueueInsights\Insights;

/**
 * Prints the job counts, the failure groups and the slowest attempts.
 */
class QueueInsightsCommand extends Command
{
    protected $signature = 'queue:insights {--json : Output as JSON}';

    protected $description = 'Display insights about queue jobs';

    /**
     * Prints the figures as tables, or as one JSON object with --json.
     */
    public function handle(Insights $insights): int
    {
        $jobs = $insights->jobCounts();
        $failures = $insights->failureGroups();
        $slowest = $insights->slowest();

        if ($this->option('json') === true) {
            $this->line(json_encode(
                ['jobs' => $jobs, 'failures' => $failures, 'slowest' => $slowest],
                JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR
            ));

            return self::SUCCESS;
        }

        $this->table(
            ['Job class', 'Jobs', 'Attempts', 'Retries', 'Longest wait (ms)', 'Longest duration (ms)'],
            array_map(array_values(...), $jobs)
        );
        $this->table(['Failures'], array_map(static fn(array $group): array => [$group['label']], $failures));
        $columns = ['job_class', 'queue', 'duration_ms', 'wait_ms', 'attempt', 'status'];
        $rows = [];
        foreach ($slowest as $record) {
            $rows[] = array_map(static fn(string $column): mixed => $record[$column] ?? '', $columns);
        }
        $this->table(['Slowest', 'Queue', 'Duration (ms)', 'Wait (ms)', 'Attempt', 'Status'], $rows);

        return self::SUCCESS;
    }
}
