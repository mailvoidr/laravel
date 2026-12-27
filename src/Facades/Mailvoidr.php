<?php

namespace Mailvoidr\Laravel\Facades;

use Illuminate\Support\Facades\Facade;
use Mailvoidr\Laravel\Client\MailvoidrClient;
use Mailvoidr\Laravel\DTO\EmailSend;
use Mailvoidr\Laravel\DTO\SandboxMessage;
use Mailvoidr\Laravel\DTO\SandboxMessageList;
use Mailvoidr\Laravel\DTO\SandboxSendResponse;
use Mailvoidr\Laravel\DTO\SendBatchResponse;
use Mailvoidr\Laravel\DTO\SendEmailResponse;

/**
 * @method static bool isLive()
 * @method static bool isSandbox()
 * @method static SendEmailResponse|SandboxSendResponse send(array $payload, ?string $idempotencyKey = null)
 * @method static SendBatchResponse sendBatch(array $emails, ?string $idempotencyKey = null)
 * @method static EmailSend getSend(string $id)
 * @method static SandboxMessageList messages(array $query = [])
 * @method static SandboxMessage message(string $id)
 * @method static string messageRaw(string $id)
 * @method static int markAllMessagesRead()
 * @method static int clearMessages()
 * @method static array createAudience(array $audience)
 * @method static array addSubscriber(string $audienceId, array $subscriber)
 * @method static array createCampaign(array $campaign)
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
