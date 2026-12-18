<?php

declare(strict_types=1);

return [

    'driver' => 'argon2id',

    // Khớp App\Services\Passwords (m=65536 KiB, t=3, p=2)
    'argon2id' => [
        'memory' => 65536,
        'threads' => 2,
        'time' => 3,
    ],
];
