<?php

namespace Mailvoidr\Laravel;

use Illuminate\Support\Str;

final class MailvoidrDefaults
{
    public const BASE_URL = 'https://api.mailvoidr.com/api/v1';

    public const FROM = 'hello@mailvoidr.com';

    public const TIMEOUT = 30;

    /** A full batch takes longer than a single request. */
    public const BATCH_TIMEOUT = 120;

    public const MAX_RETRIES = 2;

    public const VERSION = '0.5.0';

    /** Keys made before the rename start with `mvdr_` and keep working. */
    private const LIVE_KEY_PREFIXES = ['mailvoidr_live_', 'mvdr_live_'];

    private const TEST_KEY_PREFIXES = ['mailvoidr_test_', 'mvdr_test_'];

    public static function isLiveKey(string $apiKey): bool
    {
        return Str::startsWith($apiKey, self::LIVE_KEY_PREFIXES);
    }

    public static function isTestKey(string $apiKey): bool
    {
        return Str::startsWith($apiKey, self::TEST_KEY_PREFIXES);
    }
}
