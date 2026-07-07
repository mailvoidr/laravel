<?php

namespace Mailvoidr\Laravel;

final class MailvoidrDefaults
{
    public const BASE_URL = 'https://api.mailvoidr.com/api/v1';

    public const FROM = 'hello@mailvoidr.com';

    public const TIMEOUT = 30;

    public const LIVE_KEY_PREFIX = 'mvdr_live_';

    public const TEST_KEY_PREFIX = 'mvdr_test_';

    public static function isLiveKey(string $apiKey): bool
    {
        return str_starts_with($apiKey, self::LIVE_KEY_PREFIX);
    }

    public static function isTestKey(string $apiKey): bool
    {
        return str_starts_with($apiKey, self::TEST_KEY_PREFIX);
    }
}
