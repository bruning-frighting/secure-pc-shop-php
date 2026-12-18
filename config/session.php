<?php

declare(strict_types=1);

$https = filter_var(env('HTTPS', false), FILTER_VALIDATE_BOOLEAN);

return [

    // F8: phiên lưu phía server (bảng sessions) để có thể vô hiệu hóa khi đăng xuất/đổi mật khẩu.
    'driver' => 'database',

    // Idle timeout 30 phút (SESSION_IDLE_MINUTES); tuyệt đối 8 giờ do SessionGuard kiểm tra.
    'lifetime' => (int) env('SESSION_IDLE_MINUTES', 30),
    'expire_on_close' => false,

    // Mã hóa payload phiên at-rest (A04)
    'encrypt' => true,

    'files' => storage_path('framework/sessions'),
    'connection' => env('SESSION_CONNECTION'),
    'table' => 'sessions',
    'store' => env('SESSION_STORE'),
    'lottery' => [2, 100],

    // Tên cookie giống Flask: __Host-sid khi HTTPS, sid khi HTTP (dev)
    'cookie' => $https ? '__Host-sid' : 'sid',
    'path' => '/',
    'domain' => null,
    'secure' => $https,
    'http_only' => true,
    'same_site' => 'lax',
    'partitioned' => false,
];
