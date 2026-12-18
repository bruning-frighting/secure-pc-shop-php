<?php

return [
    /*
     * Thông tin cửa hàng hiển thị ở chân trang (SHOP_*).
     */
    'name' => env('SHOP_NAME') ?: 'SecurePC',
    'hotline' => env('SHOP_HOTLINE', ''),
    'email' => env('SHOP_EMAIL', ''),
    'address' => env('SHOP_ADDRESS', ''),
];
