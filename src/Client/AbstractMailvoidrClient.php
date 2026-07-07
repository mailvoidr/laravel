<?php

namespace Mailvoidr\Laravel\Client;

use Illuminate\Support\Facades\Http;
use Mailvoidr\Laravel\Exceptions\MailvoidrException;
use Mailvoidr\Laravel\MailvoidrDefaults;

abstract class AbstractMailvoidrClient
{
    public function __construct(
        protected readonly string $apiKey,
        protected readonly string $baseUrl = MailvoidrDefaults::BASE_URL,
    ) {}

    protected function request(): \Illuminate\Http\Client\PendingRequest
    {
        if ($this->apiKey === '') {
            throw new MailvoidrException($this->missingKeyMessage(), 0);
        }

        return Http::timeout(MailvoidrDefaults::TIMEOUT)
            ->acceptJson()
            ->withToken($this->apiKey);
    }

    protected function url(string $path): string
    {
        return rtrim($this->baseUrl, '/').'/'.ltrim($path, '/');
    }

    /**
     * @param  array<string, mixed>|null  $body
     */
    protected function exceptionFromResponse(int $status, ?array $body): MailvoidrException
    {
        $message = is_array($body) ? (string) ($body['error'] ?? 'Mailvoidr API request failed.') : 'Mailvoidr API request failed.';
        $errors = is_array($body['errors'] ?? null) ? $body['errors'] : [];

        return new MailvoidrException($message, $status, $errors);
    }

    abstract protected function missingKeyMessage(): string;
}
