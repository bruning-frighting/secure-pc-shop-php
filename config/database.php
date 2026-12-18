<?php

declare(strict_types=1);

return [

    'default' => env('DB_CONNECTION', 'sqlsrv'),

    'connections' => [

        // Test tự động (phpunit.xml): DB_CONNECTION=sqlite, in-memory
        'sqlite' => [
            'driver' => 'sqlite',
            'database' => env('DB_DATABASE', database_path('database.sqlite')),
            'prefix' => '',
            'foreign_key_constraints' => env('DB_FOREIGN_KEYS', true),
        ],

        // Production/dev: SQL Server, tài khoản ứng dụng shop_app (quyền tối thiểu).
        // Encrypt=yes bắt buộc; TrustServerCertificate=false (N8): kiểm tra chứng chỉ máy chủ.
        'sqlsrv' => [
            'driver' => 'sqlsrv',
            'url' => env('DB_URL'),
            'host' => env('DB_HOST', 'localhost'),
            'port' => env('DB_PORT', '1433'),
            'database' => env('DB_DATABASE', 'SecureShop'),
            'username' => env('DB_USERNAME', 'shop_app'),
            'password' => env('DB_PASSWORD', ''),
            'charset' => 'utf8',
            'prefix' => '',
            'prefix_indexes' => true,
            'encrypt' => env('DB_ENCRYPT', 'yes'),
            'trust_server_certificate' => env('DB_TRUST_SERVER_CERT', 'false'),
        ],

        // Chỉ dùng cho lệnh db:setup / db:backup / db:restore (service setup đọc .env.admin).
        // Service app KHÔNG có DB_ADMIN_* nên kết nối này không dùng được trong app.
        'sqlsrv_admin' => [
            'driver' => 'sqlsrv',
            'host' => env('DB_HOST', 'localhost'),
            'port' => env('DB_PORT', '1433'),
            'database' => 'master',
            'username' => env('DB_ADMIN_USER'),
            'password' => env('DB_ADMIN_PASSWORD'),
            'charset' => 'utf8',
            'prefix' => '',
            'prefix_indexes' => true,
            'encrypt' => env('DB_ENCRYPT', 'yes'),
            'trust_server_certificate' => env('DB_TRUST_SERVER_CERT', 'false'),
        ],
    ],

    'migrations' => [
        'table' => 'migrations',
        'update_date_on_publish' => true,
    ],

    // Thư mục sao lưu. SQL Server ghi .bak vào đường dẫn này và PHP đọc để tính SHA-256,
    // nên đường dẫn phải là volume dùng chung, được mount cùng đường dẫn trong cả hai container.
    'backup_dir' => env('DB_BACKUP_DIR', storage_path('app/backups')),
];
