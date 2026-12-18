<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

/** Ánh xạ ngoại lệ -> mã HTTP và thông điệp tiếng Việt chung. Không bao giờ trả chi tiết lỗi nội bộ. */
final class ErrorPage
{
    /** @return array{0:int,1:string,2:string} [mã, tiêu đề, thông điệp] */
    public static function resolve(Throwable $e): array
    {
        if ($e instanceof ModelNotFoundException) {
            return self::for(404);
        }
        if ($e instanceof AuthorizationException) {
            return self::for(403);
        }
        if ($e instanceof HttpExceptionInterface) {
            return self::for($e->getStatusCode());
        }

        return self::for(500);
    }

    /** @return array{0:int,1:string,2:string} */
    public static function for(int $code): array
    {
        return match ($code) {
            400 => [400, 'Yêu cầu không hợp lệ', 'Yêu cầu không hợp lệ hoặc phiên làm việc đã hết hạn. Vui lòng tải lại trang và thử lại.'],
            403 => [403, 'Không có quyền truy cập', 'Bạn không có quyền truy cập trang này.'],
            404 => [404, 'Không tìm thấy trang', 'Trang bạn tìm không tồn tại.'],
            405 => [405, 'Phương thức không được phép', 'Phương thức không được phép.'],
            413 => [413, 'Tệp quá lớn', 'Dung lượng tải lên vượt quá giới hạn cho phép.'],
            419 => [419, 'Phiên làm việc hết hạn', 'Biểu mẫu đã hết hạn. Vui lòng tải lại trang và thử lại.'],
            429 => [429, 'Quá nhiều yêu cầu', 'Bạn thao tác quá nhanh. Vui lòng đợi một lát rồi thử lại.'],
            default => $code >= 400 && $code < 600
                ? [$code, 'Lỗi hệ thống', 'Đã có lỗi xảy ra. Vui lòng thử lại sau.']
                : [500, 'Lỗi hệ thống', 'Đã có lỗi xảy ra. Vui lòng thử lại sau.'],
        };
    }
}
