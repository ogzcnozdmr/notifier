<?php

return [

    'enabled' => env('NOTIFIER_ENABLED', true),

    // "service" sends everything to the notification service, "direct" sends
    // from this application. Left empty, "service" is used when a URL is set.
    'driver' => env('NOTIFIER_DRIVER'),

    'url' => env('NOTIFIER_URL'),

    'key' => env('NOTIFIER_KEY'),

    'timeout' => 3,

    'connect_timeout' => 1,

    // Channels used by the direct driver when a notification does not name any.
    'default' => env('NOTIFIER_CHANNELS', 'telegram'),

    'channels' => [
        'telegram' => [
            'token' => env('NOTIFIER_TELEGRAM_TOKEN'),
            'chat_id' => env('NOTIFIER_TELEGRAM_CHAT_ID'),
            'thread_id' => env('NOTIFIER_TELEGRAM_THREAD_ID'),
        ],

        'mail' => [
            'to' => env('NOTIFIER_MAIL_TO'),
            'from' => env('NOTIFIER_MAIL_FROM'),
            'mailer' => env('NOTIFIER_MAIL_MAILER'),
        ],

        'slack' => [
            'webhook_url' => env('NOTIFIER_SLACK_WEBHOOK_URL'),
        ],

        'discord' => [
            'webhook_url' => env('NOTIFIER_DISCORD_WEBHOOK_URL'),
        ],

        'whatsapp' => [
            'token' => env('NOTIFIER_WHATSAPP_TOKEN'),
            'phone_number_id' => env('NOTIFIER_WHATSAPP_PHONE_NUMBER_ID'),
            'to' => env('NOTIFIER_WHATSAPP_TO'),
            'template' => env('NOTIFIER_WHATSAPP_TEMPLATE'),
            'language' => env('NOTIFIER_WHATSAPP_LANGUAGE', 'en'),
        ],

        'webhook' => [
            'url' => env('NOTIFIER_WEBHOOK_URL'),
            'secret' => env('NOTIFIER_WEBHOOK_SECRET'),
            'headers' => [],
        ],

        'database' => [
            'table' => 'notifier_notifications',
            'connection' => env('NOTIFIER_DATABASE_CONNECTION'),
        ],

        'netgsm' => [
            'username' => env('NOTIFIER_NETGSM_USERNAME'),
            'password' => env('NOTIFIER_NETGSM_PASSWORD'),
            'header' => env('NOTIFIER_NETGSM_HEADER'),
            'to' => env('NOTIFIER_NETGSM_TO'),
        ],

        'iletimerkezi' => [
            'key' => env('NOTIFIER_ILETIMERKEZI_KEY'),
            'hash' => env('NOTIFIER_ILETIMERKEZI_HASH'),
            'sender' => env('NOTIFIER_ILETIMERKEZI_SENDER'),
            'to' => env('NOTIFIER_ILETIMERKEZI_TO'),
        ],

        // Credentials is the path to the Firebase service account JSON file.
        'fcm' => [
            'credentials' => env('NOTIFIER_FCM_CREDENTIALS'),
            'tokens' => env('NOTIFIER_FCM_TOKENS'),
            'topic' => env('NOTIFIER_FCM_TOPIC'),
        ],
    ],

    'environment' => env('NOTIFIER_ENVIRONMENT'),

    // Failed requests are retried through the queue. Leave null to use the defaults.
    'queue' => [
        'connection' => env('NOTIFIER_QUEUE_CONNECTION'),
        'name' => env('NOTIFIER_QUEUE'),
    ],

    'exceptions' => [
        'level' => 'error',

        // Seconds during which the same exception is reported only once. 0 disables it.
        'throttle' => 60,

        'trace_frames' => 15,

        'with_query_string' => false,
    ],

];
