<?php

declare(strict_types=1);

$https = filter_var(env('HTTPS', false), FILTER_VALIDATE_BOOLEAN);

return [

    // Bí mật: đọc từ .env, KHÔNG ghi cứng. OTP_HMAC_KEY và DATA_ENCRYPTION_KEY phải khác APP_KEY (N3).
    'data_encryption_key' => env('DATA_ENCRYPTION_KEY', ''),
    'otp_hmac_key' => env('OTP_HMAC_KEY', ''),

    // HTTPS: bật cookie Secure và tiền tố __Host- (xem config/session.php)
    'https' => $https,
    'trust_proxy' => filter_var(env('TRUST_PROXY', false), FILTER_VALIDATE_BOOLEAN),

    // Đăng nhập
    'max_failed_logins' => (int) env('MAX_FAILED_LOGINS', 5),
    'lockout_minutes' => (int) env('LOCKOUT_MINUTES', 15),
    // Đếm sai mã 2FA theo tài khoản (cache): khóa sau mfa_max_failures lần sai trong cửa sổ mfa_failure_window_minutes
    'mfa_max_failures' => (int) env('MFA_MAX_FAILURES', 5),
    'mfa_failure_window_minutes' => (int) env('MFA_FAILURE_WINDOW_MINUTES', 15),
    'admin_require_2fa' => filter_var(env('ADMIN_REQUIRE_2FA', true), FILTER_VALIDATE_BOOLEAN),

    // Phiên: idle lấy từ session.lifetime (SESSION_IDLE_MINUTES); tuyệt đối tính theo giờ
    'session_absolute_hours' => (int) env('SESSION_ABSOLUTE_HOURS', 8),

    // OTP
    'otp_ttl_minutes' => (int) env('OTP_TTL_MINUTES', 5),
    'otp_max_attempts' => 5,
    'otp_resend_seconds' => 60,

    // Kênh gửi mã tới SĐT: auto | sms | whatsapp
    'phone_otp_channel' => strtolower(trim((string) env('PHONE_OTP_CHANNEL', 'auto'))),

    'twilio' => [
        'account_sid' => env('TWILIO_ACCOUNT_SID', ''),
        'auth_token' => env('TWILIO_AUTH_TOKEN', ''),
        'from' => env('TWILIO_FROM', ''),
        'whatsapp_from' => env('TWILIO_WHATSAPP_FROM', ''),
    ],

    // Cảnh báo bảo mật tới admin (F12)
    'alert_email' => env('ADMIN_ALERT_EMAIL', env('SHOP_EMAIL', '')),
    'alert_cooldown_seconds' => 900,
    'alert_login_flood_threshold' => 20,
    'alert_login_flood_window_minutes' => 5,
];
