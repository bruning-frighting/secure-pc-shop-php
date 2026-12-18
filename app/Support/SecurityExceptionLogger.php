<?php

declare(strict_types=1);

namespace App\Support;

use App\Exceptions\DecryptionFailed;
use App\Services\SecurityLog;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Request;
use Illuminate\Session\TokenMismatchException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

/**
 * Ghi sự kiện bảo mật cho lỗi CSRF (419), truy cập bị từ chối (403) và dữ liệu mã hóa bị sửa (DecryptionFailed:
 * GCM tag sai -> fail closed với trang lỗi chung, ghi field_tamper để cảnh báo admin).
 * Chỉ ghi tên route: không ghi URL, tham số, token hay dữ liệu người dùng.
 * Request đã được RequireRole/RequireAdmin2fa ghi rồi thì bỏ qua để không ghi trùng.
 */
final class SecurityExceptionLogger
{
    public static function record(Throwable $e, Request $request): void
    {
        if ($request->attributes->get('security_logged')) {
            return;
        }

        $route = (string) $request->route()?->getName();

        if ($e instanceof DecryptionFailed) {
            SecurityLog::event('field_tamper', "route={$route}", $request->user()?->getAuthIdentifier());

            return;
        }

        // Laravel đổi TokenMismatchException thành HttpException 419 (previous = TokenMismatchException)
        // TRƯỚC khi gọi callback render, nên phải nhận diện cả dạng đã đổi.
        if ($e instanceof TokenMismatchException || $e->getPrevious() instanceof TokenMismatchException
            || ($e instanceof HttpExceptionInterface && $e->getStatusCode() === 419)) {
            SecurityLog::event('csrf_failed', "route={$route}");

            return;
        }

        if ($e instanceof AuthorizationException
            || ($e instanceof HttpExceptionInterface && $e->getStatusCode() === 403)) {
            SecurityLog::event('access_denied', "route={$route}");
        }
    }
}
