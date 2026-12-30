<?php

namespace Mailvoidr\Laravel\Transport;

use Mailvoidr\Laravel\Client\MailvoidrClient;
use Mailvoidr\Laravel\Exceptions\MailvoidrException;
use Symfony\Component\Mailer\Envelope;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\AbstractTransport;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;
use Symfony\Component\Mime\MessageConverter;

class MailvoidrTransport extends AbstractTransport
{
    public function __construct(
        private readonly MailvoidrClient $client,
        private readonly QueuedJobTracker $jobs = new QueuedJobTracker,
    ) {
        parent::__construct();
    }

    protected function doSend(SentMessage $message): void
    {
        $email = MessageConverter::toEmail($message->getOriginalMessage());
        $envelope = $message->getEnvelope();

        $to = $this->emailAddresses($this->getRecipients($email, $envelope));

        if ($to === []) {
            throw new TransportException('Mailvoidr transport requires at least one "to" recipient.');
        }

        $payload = [
            'to' => $to,
            'subject' => (string) $email->getSubject(),
        ];

        $this->applyFrom($payload, $envelope);

        $cc = $this->emailAddresses($email->getCc());

        if ($cc !== []) {
            $payload['cc'] = $cc;
        }

        $bcc = $this->emailAddresses($email->getBcc());

        if ($bcc !== []) {
            $payload['bcc'] = $bcc;
        }

        $replyTo = $this->firstEmailAddress($email->getReplyTo());

        if ($replyTo !== null) {
            $payload['reply_to'] = $replyTo;
        }

        if (($html = $email->getHtmlBody()) !== null) {
            $payload['html'] = $html;
        }

        if (($text = $email->getTextBody()) !== null) {
            $payload['text'] = $text;
        }

        if (! isset($payload['html']) && ! isset($payload['text'])) {
            $payload['text'] = $email->getSubject() ?: ' ';
        }

        if ($email->getHtmlBody() !== null) {
            $payload['track_opens'] = true;
            $payload['track_clicks'] = true;
        }

        $payload = $this->withAttachments($payload, $email);
        $idempotencyKey = $this->jobs->idempotencyKey($payload);

        try {
            $result = $this->client->send($payload, $idempotencyKey);
        } catch (MailvoidrException $exception) {
            if ($idempotencyKey !== null && $this->alreadySent($exception)) {
                return;
            }

            throw new TransportException($exception->getMessage(), $exception->statusCode, $exception);
        }

        $email->getHeaders()->addHeader('X-Mailvoidr-Send-ID', (string) $result->id);
    }

    /**
     * An earlier attempt of the same job sent this email. Only its files differ: a PDF made
     * again is rarely the same byte for byte.
     */
    private function alreadySent(MailvoidrException $exception): bool
    {
        return $exception->statusCode === 422
            && str_contains($exception->getMessage(), 'Idempotency-Key was already used');
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function withAttachments(array $payload, Email $email): array
    {
        $contentIds = [];

        foreach ($email->getAttachments() as $index => $part) {
            $filename = $part->getPreparedHeaders()->getHeaderParameter('Content-Disposition', 'filename');
            $attachment = [
                'filename' => $filename ?? 'attachment',
                'content' => base64_encode($part->getBody()),
                'content_type' => $part->getMediaType().'/'.$part->getMediaSubtype(),
            ];

            // The HTML shows a picture by its name or by its content id. Laravel's content ids
            // are random, so a fixed one is used: a retried job must send the same HTML.
            $references = array_filter([
                $filename !== null ? "cid:{$filename}" : null,
                $part->hasContentId() ? 'cid:'.$part->getContentId() : null,
            ], fn (?string $reference) => $reference !== null
                && ! isset($contentIds[$reference])
                && str_contains((string) ($payload['html'] ?? ''), $reference));

            if ($references !== []) {
                $attachment['content_id'] = "file-{$index}@mailvoidr";
                $contentIds += array_fill_keys($references, "cid:{$attachment['content_id']}");
            }

            $payload['attachments'][] = $attachment;
        }

        if ($contentIds !== []) {
            $payload['html'] = strtr($payload['html'], $contentIds);
        }

        return $payload;
    }

    /**
     * @param  Address[]  $addresses
     * @return list<string>
     */
    private function emailAddresses(array $addresses): array
    {
        return array_values(array_filter(array_map(
            fn (Address $address) => $address->getAddress(),
            $addresses,
        )));
    }

    /**
     * @param  Address[]  $addresses
     */
    private function firstEmailAddress(array $addresses): ?string
    {
        return $addresses === [] ? null : $addresses[0]->getAddress();
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function applyFrom(array &$payload, Envelope $envelope): void
    {
        $sender = $envelope->getSender();
        $address = $sender->getAddress() ?: (string) config('mailvoidr.from_address', 'hello@mailvoidr.com');
        $name = $sender->getName() ?: config('mailvoidr.from_name');

        $payload['from'] = $address;

        if (filled($name)) {
            $payload['from_name'] = (string) $name;
        }
    }

    /**
     * @return Address[]
     */
    private function getRecipients(Email $email, Envelope $envelope): array
    {
        return array_filter(
            $envelope->getRecipients(),
            fn (Address $address) => ! in_array($address, array_merge($email->getCc(), $email->getBcc()), true),
        );
    }

    public function __toString(): string
    {
        return 'mailvoidr';
    }
}
