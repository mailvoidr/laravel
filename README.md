# Mailvoidr Laravel SDK

Official Laravel client for the [Mailvoidr](https://mailvoidr.com) email API. Supports Laravel 10–13.

Use the HTTP API when SMTP is unavailable. Set one API key — the SDK routes live delivery or sandbox capture automatically from the key prefix.

## Install

```bash
composer require mailvoidr/laravel
```

## Configure

```env
MAIL_MAILER=mailvoidr
MAILVOIDR_API_KEY=mailvoidr_live_your_key_here
MAILVOIDR_FROM_ADDRESS=hello@mail.yourdomain.com
MAILVOIDR_FROM_NAME=Acme
```

Get keys from Dashboard → **API Keys** (Live or Test tab). Older `mvdr_` keys keep working. Use a live key (`mailvoidr_live_...`) in production and a test key (`mailvoidr_test_...`) in staging or CI — same env vars, same mailer.

Laravel also reads `MAIL_FROM_ADDRESS` and `MAIL_FROM_NAME` as fallbacks.

## Laravel Mail

```php
use Illuminate\Support\Facades\Mail;
use App\Mail\WelcomeMail;

Mail::to('riya@example.com')->send(new WelcomeMail());
```

With a test API key, mail is captured in your workspace inbox instead of being delivered.

For tests, point `.env.testing` or `phpunit.xml` at a test key:

```xml
<env name="MAIL_MAILER" value="mailvoidr"/>
<env name="MAILVOIDR_API_KEY" value="mailvoidr_test_..."/>
```

Override sender per mailable:

```php
return $this->from('hello@mail.yourdomain.com', 'Acme')
    ->subject('Welcome')
    ->view('emails.welcome');
```

### Attachments

Attachments and embedded images work as usual, with `attachments()`, `attach()`, `attachData()` and `$message->embed()`:

```php
public function attachments(): array
{
    return [Attachment::fromStorage("invoices/{$this->invoice->id}.pdf")];
}
```

Files can be up to 10 MB in total per email, or per batch. An email over the limit is not sent, and a `TransportException` is thrown.

### Headers

Headers you set on a mailable, such as `List-Unsubscribe`, `References` and `In-Reply-To`, are sent with the email, and so are tags and metadata:

```php
public function headers(): Headers
{
    return new Headers(
        references: [$this->ticket->message_id],
        text: ['List-Unsubscribe' => "<{$this->unsubscribeUrl}>", 'List-Unsubscribe-Post' => 'List-Unsubscribe=One-Click'],
    );
}
```

Mailvoidr sets the `Message-ID` itself, so a `messageId` of your own is not used.

### Queued mail

When Laravel retries a queued job within 24 hours, an email that already went out is not sent again, even if an attached PDF or a header is made again. If the text or HTML changes on each attempt (a fresh signed link or the current time, for example), the retry counts as a new email.

## Direct API

```php
use Mailvoidr\Laravel\Facades\Mailvoidr;

$response = Mailvoidr::send([
    'to' => ['riya@example.com'],
    'subject' => 'Welcome to Acme',
    'html' => '<h1>Hey Riya</h1>',
]);

// Safe to retry: the same key never sends twice
Mailvoidr::send($payload, idempotencyKey: "welcome-{$user->id}");

// Send a saved template
Mailvoidr::send(['to' => 'riya@example.com', 'template_id' => '...', 'variables' => ['name' => 'Riya']]);

// Attach a file, as base64
Mailvoidr::send([
    'to' => 'riya@example.com',
    'subject' => 'Your invoice',
    'text' => 'Your invoice is attached.',
    'attachments' => [['filename' => 'invoice.pdf', 'content' => base64_encode($pdf)]],
]);

// Live key — fetch delivery status
$send = Mailvoidr::getSend($response->id); // $send->status, $send->recipients

// Test key — list captured messages
$messages = Mailvoidr::messages(['unread' => true]);
$message = Mailvoidr::message($response->id);
$raw = Mailvoidr::messageRaw($response->id);
Mailvoidr::clearMessages();
```

### Send many emails at once

`sendBatch` sends up to 100 separate emails in one request. Each email is checked on its own, so one bad email doesn't stop the rest:

```php
$batch = Mailvoidr::sendBatch([
    ['to' => 'riya@example.com', 'subject' => 'Hi Riya', 'text' => 'Hello'],
    ['to' => 'sam@example.com', 'subject' => 'Hi Sam', 'text' => 'Hello'],
], idempotencyKey: 'welcome-batch-1'); // the key is optional

foreach ($batch->results as $result) {
    echo $result->index, ' ', $result->success ? $result->id : $result->error, PHP_EOL;
}
```

Results come back in the order you sent the emails. If no email was accepted, it throws a `MailvoidrException` with the results in `$e->results`.

A timeout or a lost connection also throws a `MailvoidrException`, and then some emails may already be on their way. Use an idempotency key, and send the same batch again with the same key: emails that went out are not sent twice.

A batch can take up to 120 seconds, but Laravel stops a queued job after 60 by default and may then run it again. In a queued job, always pass an idempotency key, set the job's `$timeout` to at least 150, and keep the queue's `retry_after` higher than that.

Inject the client:

```php
use Mailvoidr\Laravel\Client\MailvoidrClient;

public function __construct(private MailvoidrClient $mailvoidr) {}
```

## Audiences and campaigns

These need a live key with the right scopes.

```php
$audience = Mailvoidr::createAudience(['name' => 'Newsletter']);

Mailvoidr::addSubscriber($audience['id'], ['email' => 'riya@example.com', 'first_name' => 'Riya']);

// Saved as a draft. You send it from the Mailvoidr dashboard.
Mailvoidr::createCampaign([
    'name' => 'March update',
    'audience_id' => $audience['id'],
    'from' => 'news@yourdomain.com',
    'subject' => 'What we shipped in March',
    'html' => '<p>...</p>',
]);
```

## Testing with Pest / PHPUnit

```xml
<env name="MAIL_MAILER" value="mailvoidr"/>
<env name="MAILVOIDR_API_KEY" value="mailvoidr_test_..."/>
```

Assert mail was captured:

```php
Mailvoidr::messages(['search' => 'Password reset'])
    ->data; // list of SandboxMessageSummary
```

Or send via Laravel Mail and inspect the sandbox inbox the same way.

## Errors

`MailvoidrException` is thrown on `402` (plan limit), `403` (wrong key type or missing scope), `422` (validation), and other non-success responses. Mail transports wrap these as `TransportException`.

Live-only methods (`getSend`) require a live key. Sandbox methods (`messages`, `message`, `messageRaw`) require a test key. `send()` and `sendBatch()` work with either prefix.

## Upgrading to 0.4

- Attachments and embedded images are now sent. Before, the email went out without them.
- Retries of a queued job no longer send the same email twice.

## Upgrading to 0.2

- `id` on `SendEmailResponse` and `EmailSend` is now a string, matching the API.
- `messageId` can be `null`.

## Optional config

Publish config:

```bash
php artisan vendor:publish --tag=mailvoidr-config
```

| Variable | Purpose |
|----------|---------|
| `MAILVOIDR_API_KEY` | Live or test API key (prefix determines behavior) |
| `MAILVOIDR_BASE_URL` | Override API base (default: production) |
| `MAILVOIDR_FROM_ADDRESS` | Default `from` for sends |
| `MAILVOIDR_FROM_NAME` | Default display name |
