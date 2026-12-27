<?php

namespace Mailvoidr\Laravel\Tests;

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Sleep;
use Mailvoidr\Laravel\Client\MailvoidrClient;
use Mailvoidr\Laravel\DTO\SandboxSendResponse;
use Mailvoidr\Laravel\DTO\SendEmailResponse;
use Mailvoidr\Laravel\Exceptions\MailvoidrException;
use Mailvoidr\Laravel\Facades\Mailvoidr;
use Mailvoidr\Laravel\MailvoidrServiceProvider;
use Orchestra\Testbench\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;

class MailvoidrTest extends TestCase
{
    private const ID = '01K9ZX4T5RD3F8Q2M7W6B1C0HE';

    private const EMAIL = ['to' => 'c@d.com', 'subject' => 's', 'text' => 't'];

    protected function getPackageProviders($app): array
    {
        return [MailvoidrServiceProvider::class];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('mailvoidr.api_key', 'mailvoidr_live_abc');
        $app['config']->set('mailvoidr.from_address', 'hello@acme.com');
        $app['config']->set('mailvoidr.from_name', 'Acme');
        $app['config']->set('mail.default', 'mailvoidr');
    }

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        Sleep::fake();
    }

    private function sent(int $index = 0): Request
    {
        return Http::recorded()[$index][0];
    }

    private function queued(): array
    {
        return ['success' => true, 'id' => self::ID, 'message_id' => null, 'status' => 'queued'];
    }

    public static function keys(): array
    {
        return [
            ['mailvoidr_live_abc', SendEmailResponse::class],
            ['mvdr_live_abc', SendEmailResponse::class],
            ['mailvoidr_test_abc', SandboxSendResponse::class],
            ['mvdr_test_abc', SandboxSendResponse::class],
        ];
    }

    #[DataProvider('keys')]
    public function test_sends_with_new_and_old_keys(string $key, string $class): void
    {
        config(['mailvoidr.api_key' => $key]);
        Http::fake(['*' => Http::response($this->queued(), 202)]);

        $response = Mailvoidr::send(self::EMAIL);

        $this->assertInstanceOf($class, $response);
        $this->assertSame(self::ID, $response->id);
        $this->assertNull($response->messageId);
        $this->assertSame('https://api.mailvoidr.com/api/v1/mail/send', $this->sent()->url());
        $this->assertTrue($this->sent()->hasHeader('Authorization', "Bearer $key"));
        $this->assertEquals(self::EMAIL + ['from' => 'hello@acme.com', 'from_name' => 'Acme'], $this->sent()->data());
    }

    public function test_rejects_an_unknown_key(): void
    {
        config(['mailvoidr.api_key' => 'nope']);
        $this->expectExceptionMessage('must start with mailvoidr_live_ or mailvoidr_test_');
        Mailvoidr::send(self::EMAIL);
    }

    public function test_get_send_keeps_the_text_id(): void
    {
        Http::fake(['*' => Http::response($this->queued() + ['to' => ['c@d.com'], 'recipients' => [['address' => 'c@d.com', 'status' => 'delivered']]])]);

        $send = Mailvoidr::getSend(self::ID);

        $this->assertSame(self::ID, $send->id);
        $this->assertSame('delivered', $send->recipients[0]['status']);
        $this->assertStringEndsWith('/mail/sends/'.self::ID, $this->sent()->url());
    }

    public function test_only_retries_when_it_is_safe(): void
    {
        Http::fakeSequence()->pushStatus(503)
            ->push('', 429, ['Retry-After' => '7'])->pushStatus(503)->push($this->queued(), 202)
            ->pushStatus(500)->pushStatus(500)->pushStatus(500);

        $this->assertSame(503, $this->failure(fn () => Mailvoidr::send(self::EMAIL))->statusCode);
        Http::assertSentCount(1);

        $this->assertSame(self::ID, Mailvoidr::send(self::EMAIL, 'order-1')->id);
        Http::assertSentCount(4);
        $this->assertTrue($this->sent(3)->hasHeader('Idempotency-Key', 'order-1'));

        $this->assertSame(500, $this->failure(fn () => Mailvoidr::getSend(self::ID))->statusCode);
        Http::assertSentCount(7);
    }

    public function test_sends_a_batch(): void
    {
        Http::fakeSequence()->pushStatus(409)->push([
            'success' => false, 'accepted' => 1, 'rejected' => 1,
            'results' => [
                ['index' => 0, 'success' => true, 'id' => self::ID, 'message_id' => null, 'status' => 'queued'],
                ['index' => 1, 'success' => false, 'status_code' => 422, 'error' => 'Bad.', 'errors' => ['from' => ['Bad.']]],
            ],
            'email_usage' => ['used' => 3, 'limit' => null, 'remaining' => null],
        ], 202);

        $bad = ['from' => 'bad', 'from_name' => null] + self::EMAIL;
        $batch = Mailvoidr::sendBatch([2 => self::EMAIL, 5 => $bad], 'b1');

        $this->assertSame([false, 1, 1, 3], [$batch->success, $batch->accepted, $batch->rejected, $batch->emailUsage['used']]);
        $this->assertSame([self::ID, 'queued', null], [$batch->results[0]->id, $batch->results[0]->status, $batch->results[0]->error]);
        $refused = $batch->results[1];
        $this->assertSame([1, false, 422, 'Bad.', ['from' => ['Bad.']]], [
            $refused->index, $refused->success, $refused->statusCode, $refused->error, $refused->errors,
        ]);

        Http::assertSentCount(2);
        $this->assertStringEndsWith('/mail/send/batch', $this->sent(1)->url());
        $this->assertTrue($this->sent(1)->hasHeader('Idempotency-Key', 'b1'));
        $this->assertEquals(
            ['emails' => [self::EMAIL + ['from' => 'hello@acme.com', 'from_name' => 'Acme'], $bad]],
            $this->sent(1)->data(),
        );
    }

    public function test_explains_a_refused_batch(): void
    {
        Http::fakeSequence()->push(['success' => false, 'accepted' => 0, 'rejected' => 1, 'results' => [
            ['index' => 0, 'success' => false, 'status_code' => 402, 'error' => 'Plan limit reached.'],
        ]], 402)->pushStatus(503);

        $e = $this->failure(fn () => Mailvoidr::sendBatch([self::EMAIL]));
        $this->assertSame([402, 'Plan limit reached.', 402], [$e->statusCode, $e->getMessage(), $e->results[0]->statusCode]);

        $this->assertSame(503, $this->failure(fn () => Mailvoidr::sendBatch([self::EMAIL], ' '))->statusCode);
        Http::assertSentCount(2);
    }

    public function test_explains_errors(): void
    {
        Http::fakeSequence()
            ->push(['error' => 'Plan limit.'], 402)
            ->push(['message' => 'Bad from.', 'errors' => ['from' => ['Bad from.']]], 422);

        $this->assertSame('Plan limit.', $this->failure(fn () => Mailvoidr::send(self::EMAIL))->getMessage());
        $e = $this->failure(fn () => Mailvoidr::send(self::EMAIL));
        $this->assertSame(['Bad from.', ['from' => ['Bad from.']]], [$e->getMessage(), $e->errors]);
    }

    private function failure(callable $call): MailvoidrException
    {
        try {
            $call();
        } catch (MailvoidrException $e) {
            return $e;
        }
        $this->fail('Expected a MailvoidrException.');
    }

    public function test_sandbox(): void
    {
        config(['mailvoidr.api_key' => 'mailvoidr_test_abc']);
        Http::fakeSequence()
            ->push(['data' => [['id' => 'm1']], 'meta' => []])
            ->push(['message' => ['id' => 'm1', 'html_body' => '<p>x</p>']])
            ->push(['raw' => "From: a@b.com\r\n\r\nhello"])
            ->push(['success' => true, 'count' => 2])
            ->push(['success' => true, 'count' => 3]);

        $this->assertSame('m1', Mailvoidr::messages(['unread' => true, 'search' => 'hi'])->data[0]->id);
        $this->assertStringEndsWith('/sandbox/messages?search=hi&unread=1', $this->sent()->url());
        $this->assertSame('<p>x</p>', Mailvoidr::message('m1')->htmlBody);
        $this->assertSame("From: a@b.com\r\n\r\nhello", Mailvoidr::messageRaw('m1'));
        $this->assertSame(2, Mailvoidr::markAllMessagesRead());
        $this->assertSame(3, Mailvoidr::clearMessages());
        $this->assertSame('DELETE', $this->sent(4)->method());

        $this->assertStringContainsString('live API key', $this->failure(fn () => Mailvoidr::getSend('x'))->getMessage());
    }

    public function test_newsletter(): void
    {
        Http::fakeSequence()
            ->push(['audience' => ['id' => 'a1']], 201)
            ->push(['subscriber' => ['status' => 'pending']], 201)
            ->push(['campaign' => ['id' => 'c1']], 201);

        $this->assertSame('a1', Mailvoidr::createAudience(['name' => 'News'])['id']);
        $this->assertSame('pending', Mailvoidr::addSubscriber('a1', ['email' => 'j@x.com'])['status']);
        $this->assertSame('c1', Mailvoidr::createCampaign(['name' => 'Launch'])['id']);
        $this->assertStringEndsWith('/mail/audiences/a1/subscribers', $this->sent(1)->url());
    }

    public function test_laravel_mail(): void
    {
        Http::fake(['*' => Http::response($this->queued(), 202)]);
        Log::shouldReceive('warning')->once();

        $sent = Mail::html('<p>Hi</p>', fn ($m) => $m->from('app@acme.com', 'App')
            ->to('to@x.com')->cc('cc@x.com')->bcc('bcc@x.com')->replyTo('r@x.com')
            ->subject('Welcome')->attachData('x', 'x.txt'));

        $data = $this->sent()->data();
        $this->assertSame([['to@x.com'], ['cc@x.com'], ['bcc@x.com']], [$data['to'], $data['cc'], $data['bcc']]);
        $this->assertSame(['app@acme.com', 'App', 'r@x.com', 'Welcome', '<p>Hi</p>'], [
            $data['from'], $data['from_name'], $data['reply_to'], $data['subject'], $data['html'],
        ]);
        $this->assertSame(self::ID, $sent->getOriginalMessage()->getHeaders()->get('X-Mailvoidr-Send-ID')->getBodyAsString());
    }
}
