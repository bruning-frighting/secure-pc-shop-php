<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Kiểm tra phiên đăng nhập ở MỌI request web: hết hạn tuyệt đối, hết hạn khi không hoạt động,
 * session_version (đổi mật khẩu / đăng xuất mọi nơi) và tài khoản còn hoạt động.
 * Fail closed: phiên thiếu khóa do SessionGuard::start() đặt -> đăng xuất.
 */
final class SessionGuard
{
    public const KEY_AUTH_AT = 'auth_at';
    public const KEY_LAST_SEEN = 'last_seen';
    public const KEY_AUTH_SV = 'auth_sv';

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if (! $user instanceof User) {
            return $next($request);
        }

        $session = $request->session();
        $now = time();
        $authAt = $session->get(self::KEY_AUTH_AT);
        $lastSeen = $session->get(self::KEY_LAST_SEEN);
        $sessionVersion = $session->get(self::KEY_AUTH_SV);
        $absolute = (int) config('security.session_absolute_hours') * 3600;
        $idle = (int) config('session.lifetime') * 60;

        if (! is_int($authAt) || ! is_int($lastSeen) || ! is_int($sessionVersion)
            || $sessionVersion !== (int) $user->session_version
            || ! $user->is_active
            || $now - $authAt > $absolute
            || $now - $lastSeen > $idle) {
            return $this->expire($request);
        }

        $session->put(self::KEY_LAST_SEEN, $now);

        return $next($request);
    }

    /** Gọi sau khi xác thực thành công: đổi mã phiên (chống session fixation) và ghi mốc thời gian. */
    public static function start(Request $request, User $user): void
    {
        $request->session()->regenerate();
        $request->session()->put(self::KEY_AUTH_AT, time());
        $request->session()->put(self::KEY_LAST_SEEN, time());
        $request->session()->put(self::KEY_AUTH_SV, (int) $user->session_version);
    }

    private function expire(Request $request): Response
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->guest(route('auth.login'))
            ->with('warning', 'Phiên đăng nhập đã hết hạn. Vui lòng đăng nhập lại.');
    }
}
