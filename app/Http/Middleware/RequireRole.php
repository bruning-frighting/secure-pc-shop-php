<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Exceptions\ConfigurationError;
use App\Models\User;
use App\Services\SecurityLog;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Symfony\Component\HttpFoundation\Response;

/**
 * Phân quyền theo vai trò (deny by default):
 * - admin: chỉ quản trị viên; admin còn phải qua RequireAdmin2fa.
 * - customer: chỉ khách hàng; quản trị viên bị chuyển về trang quản trị (tách biệt vai trò).
 * Mỗi lần chặn đều ghi sự kiện access_denied (không ghi tham số request hay dữ liệu người dùng).
 */
final class RequireRole
{
    public function handle(Request $request, Closure $next, string $role): Response
    {
        $user = $request->user();
        if (! $user instanceof User) {
            return redirect()->guest(route('auth.login'));
        }

        $route = (string) $request->route()?->getName();

        return match ($role) {
            'admin' => $user->is_admin
                ? app(RequireAdmin2fa::class)->handle($request, $next)
                : $this->deny($request, $user, "route={$route} need=admin"),
            'customer' => $user->is_admin
                ? $this->redirectAdminAway($request, $user, $route)
                : $next($request),
            default => throw new ConfigurationError("Vai trò middleware không hợp lệ: {$role}"),
        };
    }

    private function redirectAdminAway(Request $request, User $user, string $route): Response
    {
        if (! Route::has('admin.dashboard')) {
            return $this->deny($request, $user, "route={$route} need=customer");
        }

        SecurityLog::event('access_denied', "route={$route} need=customer redirect=admin", $user->id);

        return redirect()->route('admin.dashboard');
    }

    /** Ghi nhật ký rồi trả 403. Đánh dấu request để trình xử lý lỗi không ghi trùng. */
    private function deny(Request $request, User $user, string $detail): never
    {
        SecurityLog::event('access_denied', $detail, $user->id);
        $request->attributes->set('security_logged', true);

        abort(403);
    }
}
