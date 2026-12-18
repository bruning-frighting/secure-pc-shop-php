<?php

declare(strict_types=1);

$smtpPort = (int) env('SMTP_PORT', 587);

return [

    'default' => env('MAIL_MAILER', 'smtp'),

    // Để trống SMTP_HOST khi dev: Notify in nội dung ra log thay vì gửi.
    'mailers' => [
        'smtp' => [
            'transport' => 'smtp',
            'scheme' => $smtpPort === 465 ? 'smtps' : 'smtp',
            'host' => env('SMTP_HOST', ''),
            'port' => $smtpPort,
            'username' => env('SMTP_USER', ''),
            'password' => env('SMTP_PASSWORD', ''),
            'timeout' => 20,
            'local_domain' => env('MAIL_EHLO_DOMAIN'),
        ],

        'log' => [
            'transport' => 'log',
            'channel' => env('MAIL_LOG_CHANNEL'),
        ],

        'array' => [
            'transport' => 'array',
        ],
    ],

    'from' => [
        'address' => env('SMTP_FROM') ?: env('SMTP_USER', ''),
        'name' => env('SHOP_NAME', 'SecurePC'),
    ],
];
