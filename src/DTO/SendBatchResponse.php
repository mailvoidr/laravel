<?php

namespace Mailvoidr\Laravel\DTO;

final readonly class SendBatchResponse
{
    /**
     * @param  bool  $success  True only when every email was accepted.
     * @param  list<BatchEmailResult>  $results  One per email, in the order you sent them.
     * @param  array{used: int, limit: ?int, remaining: ?int}|null  $emailUsage  Live keys only.
     */
    public function __construct(
        public bool $success,
        public int $accepted,
        public int $rejected,
        public array $results,
        public ?array $emailUsage = null,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            success: (bool) $data['success'],
            accepted: (int) $data['accepted'],
            rejected: (int) $data['rejected'],
            results: array_map(BatchEmailResult::fromArray(...), $data['results']),
            emailUsage: isset($data['email_usage']) ? (array) $data['email_usage'] : null,
        );
    }
}
