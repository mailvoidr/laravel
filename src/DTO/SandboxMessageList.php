<?php

namespace Mailvoidr\Laravel\DTO;

final readonly class SandboxMessageList
{
    /**
     * @param  list<SandboxMessageSummary>  $data
     * @param  array{per_page?: int, next_cursor?: string|null, prev_cursor?: string|null}  $meta
     */
    public function __construct(
        public array $data,
        public array $meta,
    ) {}

    /**
     * @param  array<string, mixed>  $payload
     */
    public static function fromArray(array $payload): self
    {
        $items = array_values(array_map(
            fn (array $item) => SandboxMessageSummary::fromArray($item),
            (array) ($payload['data'] ?? []),
        ));

        return new self(
            data: $items,
            meta: (array) ($payload['meta'] ?? []),
        );
    }
}
