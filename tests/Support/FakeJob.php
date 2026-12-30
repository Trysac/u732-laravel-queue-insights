<?php

declare(strict_types=1);

namespace Trysac\LaravelQueueInsights\Tests\Support;

use Illuminate\Contracts\Queue\Job as JobContract;

/**
 * A job of a driver that tells nothing but its payload; it has only the methods of the contract.
 */
final class FakeJob implements JobContract
{
    /**
     * @param array<string, mixed> $payload
     */
    public function __construct(
        private readonly string $jobId = 'job-1',
        private readonly int $attempts = 1,
        private readonly string $queue = 'default',
        private readonly string $jobClass = 'App\\Jobs\\TestJob',
        private readonly array $payload = [],
        private bool $released = false,
    ) {}

    public function uuid(): ?string
    {
        $uuid = $this->payload['uuid'] ?? null;

        return is_string($uuid) ? $uuid : null;
    }

    public function getJobId(): string
    {
        return $this->jobId;
    }

    /**
     * @return array<string, mixed>
     */
    public function payload(): array
    {
        return $this->payload;
    }

    public function fire(): void {}

    public function release($delay = 0): void
    {
        $this->released = true;
    }

    public function isReleased(): bool
    {
        return $this->released;
    }

    public function delete(): void {}

    public function isDeleted(): bool
    {
        return false;
    }

    public function isDeletedOrReleased(): bool
    {
        return $this->released;
    }

    public function attempts(): int
    {
        return $this->attempts;
    }

    public function hasFailed(): bool
    {
        return false;
    }

    public function markAsFailed(): void {}

    public function fail($e = null): void {}

    public function maxTries(): ?int
    {
        return null;
    }

    public function maxExceptions(): ?int
    {
        return null;
    }

    public function timeout(): ?int
    {
        return null;
    }

    public function retryUntil(): ?int
    {
        return null;
    }

    public function getName(): string
    {
        return $this->jobClass;
    }

    public function resolveName(): string
    {
        return $this->jobClass;
    }

    public function resolveQueuedJobClass(): string
    {
        return $this->jobClass;
    }

    public function getConnectionName(): string
    {
        return 'fake';
    }

    public function getQueue(): string
    {
        return $this->queue;
    }

    public function getRawBody(): string
    {
        return json_encode($this->payload, JSON_THROW_ON_ERROR);
    }
}
