<?php

declare(strict_types=1);

return [

    'public_base_url' => env('PUBLIC_BASE_URL', 'http://localhost:8000'),

    // Phí vận chuyển (đồng). Đơn có subtotal >= free_from được miễn phí ship.
    'shipping' => [
        'fee' => (int) env('SHIPPING_FEE', 30000),
        'free_from' => (int) env('FREE_SHIP_FROM', 5000000),
    ],

    // VNPay sandbox. Để trống VNPAY_TMN_CODE/HASH_SECRET -> cổng giả lập nội bộ.
    'vnpay' => [
        'tmn_code' => env('VNPAY_TMN_CODE', ''),
        'hash_secret' => env('VNPAY_HASH_SECRET', ''),
        'url' => env('VNPAY_URL', 'https://sandbox.vnpayment.vn/paymentv2/vpcpay.html'),
    ],

    // MoMo sandbox. Endpoint cố định từ cấu hình, KHÔNG lấy từ request (A01 SSRF).
    'momo' => [
        'partner_code' => env('MOMO_PARTNER_CODE', ''),
        'access_key' => env('MOMO_ACCESS_KEY', ''),
        'secret_key' => env('MOMO_SECRET_KEY', ''),
        'endpoint' => env('MOMO_ENDPOINT', 'https://test-payment.momo.vn/v2/gateway/api/create'),
    ],

    // Cổng giả lập (mockpay) chỉ bật khi APP_ENV != production (F1).
    'mock' => [
        'enabled' => env('APP_ENV', 'production') !== 'production',
        'secret' => env('MOCK_GATEWAY_SECRET', ''),
    ],

    // Chuyển khoản VietQR (NAPAS 247)
    'bank' => [
        'bin' => env('BANK_BIN') ?: '970422',
        'name' => env('BANK_NAME') ?: 'MB Bank',
        'account_no' => env('BANK_ACCOUNT_NO') ?: '0000123456789',
        'account_name' => env('BANK_ACCOUNT_NAME') ?: 'CONG TY SECUREPC',
    ],
];
