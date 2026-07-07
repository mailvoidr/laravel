<?php

namespace Mailvoidr\Laravel\DTO;

final readonly class SandboxMessageSummary
{
    public function __construct(
        public string $id,
        public ?string $subject,
        public ?string $from,
        public ?string $to,
        public ?string $preview,
        public bool $isRead,
        public int $attachmentsCount,
        public ?string $createdAt,
        public ?float $spamScore = null,
        public ?float $htmlSupportScore = null,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            id: (string) $data['id'],
            subject: isset($data['subject']) ? (string) $data['subject'] : null,
            from: isset($data['from']) ? (string) $data['from'] : null,
            to: isset($data['to']) ? (string) $data['to'] : null,
            preview: isset($data['preview']) ? (string) $data['preview'] : null,
            isRead: (bool) ($data['is_read'] ?? false),
            attachmentsCount: (int) ($data['attachments_count'] ?? 0),
            createdAt: isset($data['created_at']) ? (string) $data['created_at'] : null,
            spamScore: isset($data['spam_score']) ? (float) $data['spam_score'] : null,
            htmlSupportScore: isset($data['html_support_score']) ? (float) $data['html_support_score'] : null,
        );
    }
}
