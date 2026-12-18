# Dựng và chạy SecurePC trên máy cá nhân (Windows, SQLite) để demo.
# Dùng:   powershell -ExecutionPolicy Bypass -File scripts\demo_local.ps1          (lần đầu hoặc chạy lại)
#         powershell -ExecutionPolicy Bypass -File scripts\demo_local.ps1 -Reset   (xóa dữ liệu demo, dựng lại từ đầu)
# Chỉ để demo cục bộ. Triển khai thật dùng Docker Compose + SQL Server (xem README).
param([switch]$Reset)

$ErrorActionPreference = 'Stop'
$root = Split-Path $PSScriptRoot -Parent
Set-Location $root

function Show-Step([string]$text) {
    Write-Host ''
    Write-Host "==> $text" -ForegroundColor Cyan
}

function Invoke-Php([string[]]$arguments) {
    Write-Host ('    php ' + ($arguments -join ' ')) -ForegroundColor DarkGray
    & php @arguments
    if ($LASTEXITCODE -ne 0) { throw "Lệnh php $($arguments -join ' ') thất bại (mã $LASTEXITCODE)" }
}

Show-Step '1. Tìm PHP 8.4'
if (-not (Get-Command php -ErrorAction SilentlyContinue)) {
    # winget cài PHP vào thư mục Packages nhưng không phải lúc nào cũng thêm vào PATH.
    $phpDir = Get-ChildItem (Join-Path $env:LOCALAPPDATA 'Microsoft\WinGet\Packages') -Directory -Filter 'PHP.PHP.8.4*' -ErrorAction SilentlyContinue |
        Select-Object -First 1
    if (-not $phpDir) { throw 'Không thấy PHP. Cài bằng: winget install PHP.PHP.8.4' }
    $env:Path = $phpDir.FullName + ';' + $env:Path
}
$phpVersion = & php -r 'echo PHP_VERSION;'
Write-Host "    PHP $phpVersion"
$modules = & php -m
foreach ($ext in 'pdo_sqlite', 'sodium', 'mbstring', 'openssl', 'intl') {
    if ($modules -notcontains $ext) { throw "PHP thiếu extension $ext (bật trong php.ini)" }
}
Write-Host '    Đủ extension: pdo_sqlite, sodium, mbstring, openssl, intl'

Show-Step '2. Kiểm tra thư viện (vendor/)'
if (-not (Test-Path 'vendor\autoload.php')) {
    throw 'Chưa có vendor/. Chạy: composer install (hoặc php composer.phar install)'
}
Write-Host '    vendor/ đã có'

$envFile = Join-Path $root '.env'
$dbFile = Join-Path $root 'database\database.sqlite'
if ($Reset) {
    Show-Step '0. -Reset: xóa .env và CSDL demo cũ'
    Remove-Item $envFile, $dbFile -ErrorAction SilentlyContinue
}

Show-Step '3. Tạo .env cho môi trường local (SQLite, email OTP ghi ra log)'
if (Test-Path $envFile) {
    Write-Host '    .env đã có, giữ nguyên'
} else {
    $lines = Get-Content (Join-Path $root '.env.example') -Encoding UTF8 | ForEach-Object {
        if ($_ -match '^DB_CONNECTION=') { 'DB_CONNECTION=sqlite' }
        elseif ($_ -match '^DB_(HOST|PORT|DATABASE|USERNAME|PASSWORD)=') { '# ' + $_ + '   (chỉ dùng cho SQL Server)' }
        elseif ($_ -match '^APP_URL=') { 'APP_URL=http://localhost:8000' }
        # Tài khoản ngân hàng GIẢ chỉ để demo hiện mã QR chuyển khoản. Bản thật để trống = tắt chuyển khoản.
        elseif ($_ -match '^BANK_BIN=') { 'BANK_BIN=970422' }
        elseif ($_ -match '^BANK_NAME=') { 'BANK_NAME="MB Bank (DEMO)"' }
        elseif ($_ -match '^BANK_ACCOUNT_NO=') { 'BANK_ACCOUNT_NO=0000123456789' }
        elseif ($_ -match '^BANK_ACCOUNT_NAME=') { 'BANK_ACCOUNT_NAME="SECUREPC DEMO"' }
        else { $_ }
    }
    # Ghi UTF-8 KHÔNG BOM (BOM làm hỏng dòng đầu khi Laravel đọc .env).
    [IO.File]::WriteAllLines($envFile, [string[]]$lines, (New-Object Text.UTF8Encoding $false))
    Write-Host '    Đã tạo .env từ .env.example: DB_CONNECTION=sqlite, APP_URL=http://localhost:8000'
}

Show-Step '4. Sinh khóa bí mật (APP_KEY, DATA_ENCRYPTION_KEY, OTP_HMAC_KEY...) - không in giá trị ra màn hình'
Invoke-Php @('artisan', 'secrets:generate')

Show-Step '5. Tạo CSDL SQLite và các bảng (migrate)'
$freshDb = -not (Test-Path $dbFile)
if ($freshDb) { New-Item $dbFile -ItemType File | Out-Null }
Invoke-Php @('artisan', 'migrate', '--force')

Show-Step '6. Nạp dữ liệu mẫu (sản phẩm, admin demo, khách demo)'
if ($freshDb) {
    Invoke-Php @('artisan', 'db:seed', '--class=DemoSeeder', '--force')
} else {
    Write-Host '    CSDL đã có dữ liệu, bỏ qua (chạy với -Reset để làm lại từ đầu)'
}
Invoke-Php @('artisan', 'optimize:clear')

Show-Step '7. Chạy máy chủ: mở http://localhost:8000  (Ctrl+C để dừng)'
Write-Host '    Tài khoản demo: admin@demo.local và khach@demo.local, mật khẩu xem database/seeders/DemoSeeder.php'
Write-Host '    Mã OTP gửi qua email/SMS ở local được ghi vào storage/logs/laravel.log. Xem mã mới nhất:'
Write-Host '    Select-String -Path storage\logs\laravel.log -Pattern "local\.INFO: \[DEV" -Context 0,1 | Select-Object -Last 1'
& php artisan serve --host=localhost --port=8000
