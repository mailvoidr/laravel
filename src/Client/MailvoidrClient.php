<?php

namespace Mailvoidr\Laravel\Client;

use Mailvoidr\Laravel\DTO\EmailSend;
use Mailvoidr\Laravel\DTO\SandboxMessage;
use Mailvoidr\Laravel\DTO\SandboxMessageList;
use Mailvoidr\Laravel\DTO\SandboxSendResponse;
use Mailvoidr\Laravel\DTO\SendBatchResponse;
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
     * Live keys (`mailvoidr_live_...`) queue delivery. Test keys (`mailvoidr_test_...`)
     * capture to the workspace sandbox inbox.
     *
     * @param  array{
     *     from?: string,
     *     from_name?: string|null,
     *     to: string|list<string>,
     *     subject?: string|null,
     *     html?: string|null,
     *     text?: string|null,
     *     cc?: string|list<string>,
     *     bcc?: string|list<string>,
     *     reply_to?: string|null,
     *     template_id?: string|null,
     *     template_version_id?: string|null,
     *     variables?: array<string, mixed>,
     *     track_opens?: bool,
     *     track_clicks?: bool,
     *     headers?: array<string, string>,
     *     attachments?: list<array{filename: string, content: string, content_type?: string|null, content_id?: string|null}>
     * }  $payload  The `content` of an attachment is base64: `base64_encode(file_get_contents($path))`.
     * @param  string|null  $idempotencyKey  A retry with the same key returns the first result
     *                                       for 24 hours and doesn't send again.
     */
    public function send(array $payload, ?string $idempotencyKey = null): SendEmailResponse|SandboxSendResponse
    {
        $this->requireKnownKey();

        // The API delivers or captures depending on the key.
        $body = $this->call('POST', 'mail/send', $this->withSender($payload), $idempotencyKey);

        return $this->isSandbox() ? SandboxSendResponse::fromArray($body) : SendEmailResponse::fromArray($body);
    }

    /**
     * Send up to 100 separate emails in one request. Each one is checked on its own, so
     * some can be accepted while others are refused: look at `results`, which is in the
     * same order as `$emails`. If no email was accepted, it throws with the reasons in the
     * exception's `results`. After a timeout or lost connection some may have gone out:
     * repeat the batch with the same idempotency key.
     *
     * @param  array<array<string, mixed>>  $emails  Each one takes the same fields as `send()`.
     * @param  string|null  $idempotencyKey  A retry with the same key within 24 hours doesn't
     *                                       send the emails that already went out again.
     */
    public function sendBatch(array $emails, ?string $idempotencyKey = null): SendBatchResponse
    {
        $this->requireKnownKey();

        // Filtering a list leaves gaps in its keys, and the API only takes a plain list.
        $emails = array_map($this->withSender(...), array_values($emails));

        return SendBatchResponse::fromArray($this->call(
            'POST',
            'mail/send/batch',
            ['emails' => $emails],
            $idempotencyKey,
            MailvoidrDefaults::BATCH_TIMEOUT,
        ));
    }

    public function getSend(string $id): EmailSend
    {
        $this->requireLiveKey();

        return EmailSend::fromArray($this->call('GET', 'mail/sends/'.rawurlencode($id)));
    }

    /**
     * Double opt-in is on unless you turn it off. Needs a live key with the audiences scope.
     *
     * @param  array{name: string, description?: string|null, double_opt_in?: bool, from_name?: string|null, from_email?: string|null}  $audience
     * @return array<string, mixed>
     */
    public function createAudience(array $audience): array
    {
        $this->requireLiveKey();

        return $this->call('POST', 'mail/audiences', $audience)['audience'];
    }

    /**
     * With double opt-in the person gets a confirmation email and stays "pending" until they confirm.
     *
     * @param  array{email: string, first_name?: string|null, last_name?: string|null, fields?: array<string, mixed>, tags?: list<string>, consent_attested?: bool, consent_text?: string|null}  $subscriber
     * @return array<string, mixed>
     */
    public function addSubscriber(string $audienceId, array $subscriber): array
    {
        $this->requireLiveKey();

        return $this->call('POST', 'mail/audiences/'.rawurlencode($audienceId).'/subscribers', $subscriber)['subscriber'];
    }

    /**
     * Save a draft campaign. You send it from the Mailvoidr dashboard.
     *
     * @param  array<string, mixed>  $campaign  `name`, `audience_id`, `from`, `subject`, `html` ...
     * @return array<string, mixed>
     */
    public function createCampaign(array $campaign): array
    {
        $this->requireLiveKey();

        return $this->call('POST', 'mail/campaigns', $campaign)['campaign'];
    }

    /**
     * @param  array{
     *     search?: string|null,
     *     unread?: bool,
     *     read?: bool,
     *     cursor?: string|null
     * }  $query
     */
    public function messages(array $query = []): SandboxMessageList
    {
        $this->requireSandboxKey();

        return SandboxMessageList::fromArray($this->call('GET', 'sandbox/messages', array_filter([
            'search' => $query['search'] ?? null,
            'unread' => ($query['unread'] ?? false) ? 1 : null,
            'read' => ($query['read'] ?? false) ? 1 : null,
            'cursor' => $query['cursor'] ?? null,
        ], fn ($value) => $value !== null && $value !== '')));
    }

    /** One captured message. Marks it as read. */
    public function message(string $id): SandboxMessage
    {
        $this->requireSandboxKey();

        return SandboxMessage::fromArray($this->call('GET', 'sandbox/messages/'.rawurlencode($id))['message']);
    }

    /** The full MIME source of a captured message. */
    public function messageRaw(string $id): string
    {
        $this->requireSandboxKey();

        return (string) $this->call('GET', 'sandbox/messages/'.rawurlencode($id).'/raw')['raw'];
    }

    /** Mark every captured message as read. Returns how many changed. */
    public function markAllMessagesRead(): int
    {
        $this->requireSandboxKey();

        return (int) $this->call('POST', 'sandbox/messages/mark-all-read')['count'];
    }

    /** Delete every captured message. Returns how many were deleted. */
    public function clearMessages(): int
    {
        $this->requireSandboxKey();

        return (int) $this->call('DELETE', 'sandbox/messages')['count'];
    }

    /**
     * Fills in the sender from the config when the email doesn't have one.
     *
     * @param  array<string, mixed>  $email
     * @return array<string, mixed>
     */
    private function withSender(array $email): array
    {
        $email['from'] ??= (string) config('mailvoidr.from_address', MailvoidrDefaults::FROM);

        if (! array_key_exists('from_name', $email) && filled(config('mailvoidr.from_name'))) {
            $email['from_name'] = (string) config('mailvoidr.from_name');
        }

        return $email;
    }

    private function requireLiveKey(): void
    {
        if ($this->isLive()) {
            return;
        }

        throw new MailvoidrException(
            $this->isSandbox()
                ? 'This operation requires a live API key (mailvoidr_live_...).'
                : 'MAILVOIDR_API_KEY must start with mailvoidr_live_ or mailvoidr_test_.',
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
                ? 'This operation requires a test API key (mailvoidr_test_...).'
                : 'MAILVOIDR_API_KEY must start with mailvoidr_live_ or mailvoidr_test_.',
            0,
        );
    }

    private function requireKnownKey(): void
    {
        if (! $this->isLive() && ! $this->isSandbox()) {
            throw new MailvoidrException('MAILVOIDR_API_KEY must start with mailvoidr_live_ or mailvoidr_test_.', 0);
        }
    }

    protected function missingKeyMessage(): string
    {
        return 'MAILVOIDR_API_KEY is not configured.';
    }
}
