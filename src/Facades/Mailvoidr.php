<?php

namespace Mailvoidr\Laravel\Facades;

use Illuminate\Support\Facades\Facade;
use Mailvoidr\Laravel\Client\MailvoidrClient;
use Mailvoidr\Laravel\DTO\EmailSend;
use Mailvoidr\Laravel\DTO\SandboxMessage;
use Mailvoidr\Laravel\DTO\SandboxMessageList;
use Mailvoidr\Laravel\DTO\SandboxSendResponse;
use Mailvoidr\Laravel\DTO\SendEmailResponse;

/**
 * @method static bool isLive()
 * @method static bool isSandbox()
 * @method static SendEmailResponse|SandboxSendResponse send(array $payload)
 * @method static EmailSend getSend(int|string $id)
 * @method static SandboxMessageList messages(array $query = [])
 * @method static SandboxMessage message(string $id)
 * @method static string messageRaw(string $id)
 *
 * @see MailvoidrClient
 */
class Mailvoidr extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return MailvoidrClient::class;
    }
}
