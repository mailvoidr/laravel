<?php

namespace Mailvoidr\Laravel\DTO;

final readonly class SandboxSendResponse
{
    public function __construct(
        public bool $success,
        public string $id,
        public string $messageId,
        public string $status,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            success: (bool) ($data['success'] ?? true),
            id: (string) $data['id'],
            messageId: (string) $data['message_id'],
            status: (string) $data['status'],
        );
    }
}
