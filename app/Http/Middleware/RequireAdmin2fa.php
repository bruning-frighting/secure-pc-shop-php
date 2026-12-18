<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\User;
use App\Services\SecurityLog;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Quản trị viên bắt buộc có 2FA (ADMIN_REQUIRE_2FA): chưa bật thì chỉ được vào trang bảo mật / đăng xuất. */
final class RequireAdmin2fa
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if (! $user instanceof User || ! $user->is_admin || ! config('security.admin_require_2fa') || $user->has_mfa) {
            return $next($request);
        }

        $name = (string) $request->route()?->getName();
        if (str_starts_with($name, 'account.') || $name === 'auth.logout') {
            return $next($request);
        }

        SecurityLog::event('access_denied', "route={$name} reason=admin_2fa_required", $user->id);

        return redirect()->route('account.security')
            ->with('warning', 'Quản trị viên phải bật xác minh hai lớp trước khi tiếp tục.');
    }
}
