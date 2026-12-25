<?php

use Mailvoidr\Laravel\MailvoidrDefaults;

return [
    /*
    |--------------------------------------------------------------------------
    | API key
    |--------------------------------------------------------------------------
    |
    | Live keys (`mailvoidr_live_...`) send mail for real delivery. Test keys
    | (`mailvoidr_test_...`) capture mail to your workspace sandbox inbox.
    | The SDK routes requests automatically based on the key prefix.
    |
    */
    'api_key' => env('MAILVOIDR_API_KEY'),

    'from_address' => env('MAILVOIDR_FROM_ADDRESS', env('MAIL_FROM_ADDRESS', MailvoidrDefaults::FROM)),

    'from_name' => env('MAILVOIDR_FROM_NAME', env('MAIL_FROM_NAME')),

    'base_url' => env('MAILVOIDR_BASE_URL', MailvoidrDefaults::BASE_URL),
];
