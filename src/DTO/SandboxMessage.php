<?php

namespace Mailvoidr\Laravel\DTO;

final readonly class SandboxMessage
{
    /**
     * @param  list<array<string, mixed>>  $attachments
     * @param  list<array<string, mixed>>  $headers
     * @param  array<string, mixed>|null  $analysis
     */
    public function __construct(
        public string $id,
        public ?string $subject,
        public ?string $from,
        public ?string $to,
        public ?string $cc,
        public ?string $bcc,
        public ?string $htmlBody,
        public ?string $textBody,
        public ?int $size,
        public ?string $formattedSize,
        public bool $isRead,
        public ?string $createdAt,
        public array $attachments = [],
        public array $headers = [],
        public ?array $analysis = null,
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
            cc: isset($data['cc']) ? (string) $data['cc'] : null,
            bcc: isset($data['bcc']) ? (string) $data['bcc'] : null,
            htmlBody: isset($data['html_body']) ? (string) $data['html_body'] : null,
            textBody: isset($data['text_body']) ? (string) $data['text_body'] : null,
            size: isset($data['size']) ? (int) $data['size'] : null,
            formattedSize: isset($data['formatted_size']) ? (string) $data['formatted_size'] : null,
            isRead: (bool) ($data['is_read'] ?? false),
            createdAt: isset($data['created_at']) ? (string) $data['created_at'] : null,
            attachments: array_values((array) ($data['attachments'] ?? [])),
            headers: array_values((array) ($data['headers'] ?? [])),
            analysis: isset($data['analysis']) ? (array) $data['analysis'] : null,
        );
    }
}
