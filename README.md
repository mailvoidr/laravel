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
MAILVOIDR_API_KEY=mvdr_live_your_key_here
MAILVOIDR_FROM_ADDRESS=hello@mail.yourdomain.com
MAILVOIDR_FROM_NAME=Acme
```

Get keys from Dashboard → **API Keys** (Live or Test tab). Use a live key (`mvdr_live_...`) in production and a test key (`mvdr_test_...`) in staging or CI — same env vars, same mailer.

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
<env name="MAILVOIDR_API_KEY" value="mvdr_test_..."/>
```

Override sender per mailable:

```php
return $this->from('hello@mail.yourdomain.com', 'Acme')
    ->subject('Welcome')
    ->view('emails.welcome');
```

## Direct API

```php
use Mailvoidr\Laravel\Facades\Mailvoidr;

$response = Mailvoidr::send([
    'to' => ['riya@example.com'],
    'subject' => 'Welcome to Acme',
    'html' => '<h1>Hey Riya</h1>',
]);

// Live key — fetch delivery status
$send = Mailvoidr::getSend($response->id);

// Test key — list captured messages
$messages = Mailvoidr::messages(['unread' => true]);
$message = Mailvoidr::message($response->id);
$raw = Mailvoidr::messageRaw($response->id);
```

Inject the client:

```php
use Mailvoidr\Laravel\Client\MailvoidrClient;

public function __construct(private MailvoidrClient $mailvoidr) {}
```

## Testing with Pest / PHPUnit

```xml
<env name="MAIL_MAILER" value="mailvoidr"/>
<env name="MAILVOIDR_API_KEY" value="mvdr_test_..."/>
```

Assert mail was captured:

```php
Mailvoidr::messages(['search' => 'Password reset'])
    ->data; // list of SandboxMessageSummary
```

Or send via Laravel Mail and inspect the sandbox inbox the same way.

## Errors

`MailvoidrException` is thrown on `402` (plan limit), `403` (wrong key type or missing scope), `422` (validation), and other non-success responses. Mail transports wrap these as `TransportException`.

Live-only methods (`getSend`) require a live key. Sandbox methods (`messages`, `message`, `messageRaw`) require a test key. `send()` works with either prefix.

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
