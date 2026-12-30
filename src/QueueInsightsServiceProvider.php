<?php

declare(strict_types=1);

namespace Trysac\LaravelQueueInsights;

use Illuminate\Queue\Events\JobExceptionOccurred;
use Illuminate\Queue\Events\JobFailed;
use Illuminate\Queue\Events\JobProcessed;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Queue\Events\JobTimedOut;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;
use Trysac\LaravelQueueInsights\Console\QueueInsightsCommand;

/**
 * Connects Insights to the queue events and registers the migration and the command.
 */
class QueueInsightsServiceProvider extends ServiceProvider
{
    /**
     * Registers one shared Insights, which keeps the start times of the attempts in progress.
     */
    public function register(): void
    {
        $this->app->singleton(Insights::class, static fn(): Insights => new Insights());
    }

    /**
     * Loads the migration, the command and the event listeners.
     */
    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__ . '/database/migrations');
        $this->commands([QueueInsightsCommand::class]);

        Event::listen(JobProcessing::class, [Insights::class, 'handleJobProcessing']);
        Event::listen(JobProcessed::class, [Insights::class, 'handleJobProcessed']);
        Event::listen(JobExceptionOccurred::class, [Insights::class, 'handleJobExceptionOccurred']);
        Event::listen(JobFailed::class, [Insights::class, 'handleJobFailed']);
        Event::listen(JobTimedOut::class, [Insights::class, 'handleJobTimedOut']);
    }
}
