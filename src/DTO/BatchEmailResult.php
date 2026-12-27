<?php

namespace Mailvoidr\Laravel\DTO;

/** The result of one email in a batch. */
final readonly class BatchEmailResult
{
    /**
     * @param  int  $index  Position of the email in the list you sent, from 0.
     * @param  string|null  $id  Set when the email was accepted.
     * @param  int|null  $statusCode  Refused emails only: the status it would have had if sent alone, e.g. 402 or 422.
     * @param  array<string, list<string>>  $errors
     */
    public function __construct(
        public int $index,
        public bool $success,
        public ?string $id = null,
        public ?string $messageId = null,
        public ?string $status = null,
        public ?int $statusCode = null,
        public ?string $error = null,
        public array $errors = [],
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            index: (int) $data['index'],
            success: (bool) $data['success'],
            id: isset($data['id']) ? (string) $data['id'] : null,
            messageId: isset($data['message_id']) ? (string) $data['message_id'] : null,
            status: isset($data['status']) ? (string) $data['status'] : null,
            statusCode: isset($data['status_code']) ? (int) $data['status_code'] : null,
            error: isset($data['error']) ? (string) $data['error'] : null,
            errors: (array) ($data['errors'] ?? []),
        );
    }
}
