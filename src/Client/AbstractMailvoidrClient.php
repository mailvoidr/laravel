<?php

namespace Mailvoidr\Laravel\Client;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Mailvoidr\Laravel\DTO\BatchEmailResult;
use Mailvoidr\Laravel\Exceptions\MailvoidrException;
use Mailvoidr\Laravel\MailvoidrDefaults;

abstract class AbstractMailvoidrClient
{
    public function __construct(
        #[\SensitiveParameter] protected readonly string $apiKey,
        protected readonly string $baseUrl = MailvoidrDefaults::BASE_URL,
    ) {}

    protected function request(int $timeout = MailvoidrDefaults::TIMEOUT): PendingRequest
    {
        if ($this->apiKey === '') {
            throw new MailvoidrException($this->missingKeyMessage(), 0);
        }

        return Http::timeout($timeout)
            ->acceptJson()
            ->asJson()
            ->withoutRedirecting()
            ->withUserAgent('mailvoidr-laravel/'.MailvoidrDefaults::VERSION)
            ->withToken($this->apiKey);
    }

    /**
     * Reads and sends with an idempotency key are retried after a network error,
     * 409, 429 or 5xx. Nothing else is, so an email is never sent twice.
     *
     * @param  array<string, mixed>  $data  Query for GET, otherwise the JSON body.
     * @return array<string, mixed>
     */
    protected function call(
        string $method,
        string $path,
        array $data = [],
        ?string $idempotencyKey = null,
        int $timeout = MailvoidrDefaults::TIMEOUT,
    ): array {
        // The API ignores a blank key, so retrying with one could send twice.
        $hasKey = $idempotencyKey !== null && trim($idempotencyKey) !== '';
        $attempts = $method === 'GET' || $hasKey ? 1 + MailvoidrDefaults::MAX_RETRIES : 1;

        for ($attempt = 1; ; $attempt++) {
            $request = $this->request($timeout);

            if ($hasKey) {
                $request->withHeaders(['Idempotency-Key' => $idempotencyKey]);
            }

            try {
                $response = $request->send($method, $this->url($path), $data === [] ? [] : [
                    $method === 'GET' ? 'query' : 'json' => $data,
                ]);
            } catch (ConnectionException $exception) {
                if ($attempt < $attempts) {
                    Sleep::for($this->delay($attempt))->milliseconds();

                    continue;
                }

                throw new MailvoidrException('Could not reach Mailvoidr: '.$exception->getMessage(), 0, [], $exception);
            }

            // 409: an earlier attempt with the same idempotency key is still running.
            if ($attempt < $attempts && (in_array($response->status(), [409, 429], true) || $response->serverError())) {
                Sleep::for($this->delay($attempt, $response))->milliseconds();

                continue;
            }

            $body = $response->json();

            if ($response->successful() && is_array($body)) {
                return $body;
            }

            throw $this->exceptionFromResponse($response->status(), is_array($body) ? $body : null);
        }
    }

    private function delay(int $attempt, ?Response $response = null): int
    {
        $retryAfter = (string) $response?->header('Retry-After');

        return ctype_digit($retryAfter)
            ? min((int) $retryAfter, 30) * 1000
            : 500 * 2 ** ($attempt - 1) + random_int(0, 250);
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
        $errors = is_array($body['errors'] ?? null) ? $body['errors'] : [];
        $results = is_array($body['results'] ?? null) ? $body['results'] : [];
        // A batch where every email was refused has its reasons in the results.
        $message = $body['error'] ?? $body['message'] ?? $results[0]['error'] ?? null;

        return new MailvoidrException(
            is_string($message) && $message !== '' ? $message : "Mailvoidr API request failed (HTTP {$status}).",
            $status,
            $errors,
            results: array_map(BatchEmailResult::fromArray(...), $results),
        );
    }

    abstract protected function missingKeyMessage(): string;
}
