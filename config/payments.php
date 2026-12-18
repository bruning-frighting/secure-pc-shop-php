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

    // Chuyển khoản VietQR (NAPAS 247). KHÔNG có số tài khoản mặc định: thiếu cấu hình thì tắt phương thức
    // chuyển khoản (fail closed), tránh khách chuyển tiền vào một tài khoản mẫu không thuộc cửa hàng.
    'bank' => [
        'bin' => (string) env('BANK_BIN', ''),
        'name' => (string) env('BANK_NAME', ''),
        'account_no' => (string) env('BANK_ACCOUNT_NO', ''),
        'account_name' => (string) env('BANK_ACCOUNT_NAME', ''),
    ],

    // A06: đơn trả trước chưa thanh toán quá hạn sẽ bị hủy và hoàn tồn kho (lệnh orders:expire-unpaid).
    // Cổng VNPay/MoMo: link thanh toán hết hạn sau 15 phút nên 30 phút là đủ. Chuyển khoản chờ admin đối soát.
    'unpaid_ttl_minutes' => (int) env('UNPAID_ORDER_TTL_MINUTES', 30),
    // Thời hạn link thanh toán VNPay (vnp_ExpireDate) và thời gian chờ thêm IPN đến muộn: trong khoảng này
    // đơn đang được thanh toán không bị hủy quá hạn.
    'gateway_link_minutes' => (int) env('GATEWAY_LINK_MINUTES', 15),
    'ipn_grace_minutes' => (int) env('IPN_GRACE_MINUTES', 15),
    'bank_unpaid_ttl_hours' => (int) env('BANK_UNPAID_ORDER_TTL_HOURS', 24),
];
