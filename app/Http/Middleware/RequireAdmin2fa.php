<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\User;
use App\Services\SecurityLog;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Quản trị viên bắt buộc có 2FA MẠNH (passkey / ứng dụng xác thực, ADMIN_REQUIRE_2FA): chưa có thì chỉ được vào trang bảo mật / đăng xuất. */
final class RequireAdmin2fa
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if (! $user instanceof User || ! $user->is_admin || ! config('security.admin_require_2fa') || $user->has_strong_mfa) {
            return $next($request);
        }

        $name = (string) $request->route()?->getName();
        if (str_starts_with($name, 'account.') || $name === 'auth.logout') {
            return $next($request);
        }

        SecurityLog::event('access_denied', "route={$name} reason=admin_2fa_required", $user->id);

        return redirect()->route('account.security')
            ->with('warning', 'Quản trị viên phải bật ứng dụng xác thực hoặc khóa bảo mật (passkey) trước khi tiếp tục. Mã qua email/SMS không được chấp nhận cho tài khoản quản trị.');
    }
}
