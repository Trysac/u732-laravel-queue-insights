<?php

declare(strict_types=1);

namespace Trysac\LaravelQueueInsights;

use Illuminate\Database\Eloquent\Model;

/**
 * One attempt of a queue job.
 *
 * @property int $id
 * @property string $job_uuid the same for every attempt of one job
 * @property string $job_class
 * @property string $queue
 * @property int $attempt
 * @property string $status processed, failed or released
 * @property int|null $wait_ms null when the queue driver does not tell since when the attempt was available
 * @property int $duration_ms
 * @property string|null $exception_class
 * @property string|null $exception_message
 * @property \Illuminate\Support\Carbon $created_at
 * @property \Illuminate\Support\Carbon $updated_at
 */
class JobRecord extends Model
{
    /** The attempt finished without an exception and was not released. */
    public const string PROCESSED = 'processed';

    /** The attempt ended with an exception or a timeout, or the job was marked as failed. */
    public const string FAILED = 'failed';

    /** The attempt put the job back on the queue for another try. */
    public const string RELEASED = 'released';

    protected $table = 'queue_insights_jobs';

    protected $guarded = [];
}
