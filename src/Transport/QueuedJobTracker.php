<?php

namespace Mailvoidr\Laravel\Transport;

use Illuminate\Contracts\Queue\Job;
use Illuminate\Queue\Jobs\SyncJob;

/**
 * Knows which queued job is running, so a retry of that job can send its emails
 * with the same idempotency keys and nobody gets them twice.
 */
class QueuedJobTracker
{
    private ?string $jobId = null;

    /** @var array<string, int> How often this attempt has sent each email. */
    private array $sends = [];

    public function start(Job $job): void
    {
        // Sync jobs are never retried, and can run inside a queued job that is.
        if ($job instanceof SyncJob) {
            return;
        }

        // The uuid stays the same when the queue runs the job again.
        $this->jobId = $job->uuid();
        $this->sends = [];
    }

    public function finish(Job $job): void
    {
        if ($job instanceof SyncJob) {
            return;
        }

        $this->jobId = null;
        $this->sends = [];
    }

    /**
     * The content is part of the key, except its headers and the bytes of its files, which often
     * change when they are made again. That way a job that sends several emails, or picks up where it
     * left off, never has one email mistaken for another. The count keeps identical emails
     * sent on purpose by one job apart.
     *
     * @param  array<string, mixed>  $payload
     */
    public function idempotencyKey(array $payload): ?string
    {
        if ($this->jobId === null) {
            return null;
        }

        foreach ($payload['attachments'] ?? [] as $index => $attachment) {
            unset($payload['attachments'][$index]['content']);
        }

        unset($payload['headers']);

        $hash = hash('sha256', serialize($payload));
        $this->sends[$hash] = ($this->sends[$hash] ?? 0) + 1;

        return "laravel-{$this->jobId}-{$hash}-{$this->sends[$hash]}";
    }
}
