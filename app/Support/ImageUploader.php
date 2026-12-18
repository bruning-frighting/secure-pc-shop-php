<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Http\UploadedFile;

/**
 * Xử lý ảnh sản phẩm tải lên (tương đương admin.save_image bản Flask).
 *
 * - Kiểm tra dung lượng (≤ 2 MB), MIME thật (finfo trên nội dung đã đọc, không tin tên/Content-Type do client gửi),
 *   kích thước khai báo trong header (getimagesize) trước khi giải mã để chặn ảnh "bom" điểm ảnh.
 * - Giải mã rồi mã hóa lại thành WebP (cạnh dài ≤ 1400px): loại bỏ EXIF/payload lạ.
 * - Tên file ngẫu nhiên, không dùng tên người dùng gửi lên.
 *
 * encode() không ghi đĩa; store() mới ghi. Lỗi đầu vào ném \InvalidArgumentException với thông báo tiếng Việt.
 */
final class ImageUploader
{
    public const MAX_BYTES = 2 * 1024 * 1024;

    public const MAX_PIXELS = 30_000_000;

    public const MAX_IMAGES = 6;

    private const MAX_SIDE = 1400;

    private const WEBP_QUALITY = 86;

    /** @var array<string, int> MIME thật => loại ảnh getimagesize */
    private const ALLOWED = [
        'image/jpeg' => IMAGETYPE_JPEG,
        'image/png' => IMAGETYPE_PNG,
        'image/webp' => IMAGETYPE_WEBP,
    ];

    /** Trả về bytes WebP đã chuẩn hóa. Không ghi file. */
    public static function encode(UploadedFile $file): string
    {
        $path = $file->getRealPath();
        if (! $file->isValid() || $path === false || ! is_file($path)) {
            throw new \InvalidArgumentException('Tệp tải lên không hợp lệ.');
        }

        $size = filesize($path);
        if ($size === false || $size > self::MAX_BYTES) {
            throw new \InvalidArgumentException('Mỗi ảnh tối đa 2 MB.');
        }

        $bytes = file_get_contents($path);
        if ($bytes === false || $bytes === '') {
            throw new \InvalidArgumentException('Tệp tải lên không hợp lệ.');
        }

        // Đọc nội dung một lần rồi kiểm tra MIME trên bytes (không mở lại đường dẫn).
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->buffer($bytes);
        if (! is_string($mime) || ! isset(self::ALLOWED[$mime])) {
            throw new \InvalidArgumentException('Chỉ chấp nhận ảnh JPG, PNG hoặc WEBP.');
        }

        $info = @getimagesize($path);
        if ($info === false || $info[2] !== self::ALLOWED[$mime]) {
            throw new \InvalidArgumentException('Tệp không phải ảnh hợp lệ.');
        }

        [$width, $height] = [(int) $info[0], (int) $info[1]];
        if ($width <= 0 || $height <= 0 || $width * $height > self::MAX_PIXELS) {
            throw new \InvalidArgumentException('Ảnh quá lớn (vượt quá 30 triệu điểm ảnh).');
        }

        $source = @imagecreatefromstring($bytes);
        if ($source === false) {
            throw new \InvalidArgumentException('Không đọc được ảnh. Vui lòng thử ảnh khác.');
        }

        $scale = min(1.0, self::MAX_SIDE / max($width, $height));
        $newW = max(1, (int) round($width * $scale));
        $newH = max(1, (int) round($height * $scale));

        $target = imagecreatetruecolor($newW, $newH);
        imagealphablending($target, false);
        imagesavealpha($target, true);
        imagecopyresampled($target, $source, 0, 0, 0, 0, $newW, $newH, $width, $height);

        ob_start();
        $ok = imagewebp($target, null, self::WEBP_QUALITY);
        $encoded = ob_get_clean();

        imagedestroy($source);
        imagedestroy($target);

        if ($ok === false || ! is_string($encoded) || $encoded === '') {
            throw new \InvalidArgumentException('Không mã hóa được ảnh. Vui lòng thử ảnh khác.');
        }

        return $encoded;
    }

    /** Ghi bytes WebP vào thư mục uploads (mặc định public/uploads), trả về tên file ngẫu nhiên. */
    public static function store(string $bytes): string
    {
        $dir = public_path('uploads');
        if (! is_dir($dir) && ! mkdir($dir, 0755, true) && ! is_dir($dir)) {
            throw new \RuntimeException('Không tạo được thư mục uploads.');
        }

        $name = bin2hex(random_bytes(16)).'.webp';
        if (file_put_contents($dir.DIRECTORY_SEPARATOR.$name, $bytes, LOCK_EX) === false) {
            throw new \RuntimeException('Không ghi được file ảnh.');
        }

        return $name;
    }
}
