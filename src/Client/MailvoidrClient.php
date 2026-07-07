<?php

namespace Mailvoidr\Laravel\Client;

use Mailvoidr\Laravel\DTO\EmailSend;
use Mailvoidr\Laravel\DTO\SandboxMessage;
use Mailvoidr\Laravel\DTO\SandboxMessageList;
use Mailvoidr\Laravel\DTO\SandboxSendResponse;
use Mailvoidr\Laravel\DTO\SendEmailResponse;
use Mailvoidr\Laravel\Exceptions\MailvoidrException;
use Mailvoidr\Laravel\MailvoidrDefaults;

class MailvoidrClient extends AbstractMailvoidrClient
{
    public function isLive(): bool
    {
        return MailvoidrDefaults::isLiveKey($this->apiKey);
    }

    public function isSandbox(): bool
    {
        return MailvoidrDefaults::isTestKey($this->apiKey);
    }

    /**
     * Send or capture an email, depending on the API key prefix.
     *
     * Live keys (`mvdr_live_...`) queue delivery. Test keys (`mvdr_test_...`)
     * capture to the workspace sandbox inbox.
     *
     * @param  array{
     *     from?: string,
     *     from_name?: string|null,
     *     to: list<string>,
     *     subject: string,
     *     html?: string|null,
     *     text?: string|null,
     *     cc?: list<string>,
     *     bcc?: list<string>,
     *     reply_to?: string|null,
     *     track_opens?: bool,
     *     track_clicks?: bool
     * }  $payload
     */
    public function send(array $payload): SendEmailResponse|SandboxSendResponse
    {
        if ($this->isLive()) {
            return $this->sendLive($payload);
        }

        if ($this->isSandbox()) {
            return $this->sendSandbox($payload);
        }

        throw $this->invalidKeyException();
    }

    public function getSend(int|string $id): EmailSend
    {
        $this->requireLiveKey();

        $response = $this->request()->get($this->url("mail/sends/{$id}"));

        if ($response->successful()) {
            return EmailSend::fromArray($response->json());
        }

        throw $this->exceptionFromResponse($response->status(), $response->json());
    }

    /**
     * @param  array{
     *     search?: string|null,
     *     unread?: bool,
     *     cursor?: string|null
     * }  $query
     */
    public function messages(array $query = []): SandboxMessageList
    {
        $this->requireSandboxKey();

        $response = $this->request()->get($this->url('sandbox/messages'), array_filter([
            'search' => $query['search'] ?? null,
            'unread' => ($query['unread'] ?? false) ? 1 : null,
            'cursor' => $query['cursor'] ?? null,
        ], fn ($value) => $value !== null && $value !== ''));

        if ($response->successful()) {
            return SandboxMessageList::fromArray($response->json());
        }

        throw $this->exceptionFromResponse($response->status(), $response->json());
    }

    public function message(string $id): SandboxMessage
    {
        $this->requireSandboxKey();

        $response = $this->request()->get($this->url("sandbox/messages/{$id}"));

        if ($response->successful()) {
            $body = $response->json();

            return SandboxMessage::fromArray(is_array($body['message'] ?? null) ? $body['message'] : $body);
        }

        throw $this->exceptionFromResponse($response->status(), $response->json());
    }

    public function messageRaw(string $id): string
    {
        $this->requireSandboxKey();

        $response = $this->request()->get($this->url("sandbox/messages/{$id}/raw"));

        if ($response->successful()) {
            return (string) ($response->json('raw') ?? '');
        }

        throw $this->exceptionFromResponse($response->status(), $response->json());
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function sendLive(array $payload): SendEmailResponse
    {
        $payload['from'] ??= (string) config('mailvoidr.from_address', MailvoidrDefaults::FROM);

        if (! array_key_exists('from_name', $payload) && filled(config('mailvoidr.from_name'))) {
            $payload['from_name'] = (string) config('mailvoidr.from_name');
        }

        $response = $this->request()->post($this->url('mail/send'), $payload);

        if ($response->successful()) {
            return SendEmailResponse::fromArray($response->json());
        }

        throw $this->exceptionFromResponse($response->status(), $response->json());
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function sendSandbox(array $payload): SandboxSendResponse
    {
        $payload['from'] ??= (string) config('mailvoidr.from_address', MailvoidrDefaults::FROM);

        $response = $this->request()->post($this->url('sandbox/send'), $payload);

        if ($response->successful()) {
            return SandboxSendResponse::fromArray($response->json());
        }

        throw $this->exceptionFromResponse($response->status(), $response->json());
    }

    private function requireLiveKey(): void
    {
        if ($this->isLive()) {
            return;
        }

        throw new MailvoidrException(
            $this->isSandbox()
                ? 'This operation requires a live API key (mvdr_live_...).'
                : 'MAILVOIDR_API_KEY must start with mvdr_live_ or mvdr_test_.',
            0,
        );
    }

    private function requireSandboxKey(): void
    {
        if ($this->isSandbox()) {
            return;
        }

        throw new MailvoidrException(
            $this->isLive()
                ? 'This operation requires a test API key (mvdr_test_...).'
                : 'MAILVOIDR_API_KEY must start with mvdr_live_ or mvdr_test_.',
            0,
        );
    }

    private function invalidKeyException(): MailvoidrException
    {
        return new MailvoidrException('MAILVOIDR_API_KEY must start with mvdr_live_ or mvdr_test_.', 0);
    }

    protected function missingKeyMessage(): string
    {
        return 'MAILVOIDR_API_KEY is not configured.';
    }
}
