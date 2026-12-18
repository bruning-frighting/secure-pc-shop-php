<?php

namespace App\Http\Controllers\Auth\Concerns;

use App\Exceptions\OtpError;
use App\Http\Middleware\SessionGuard;
use App\Models\User;
use App\Services\Otp;
use App\Services\SecurityLog;
use App\Support\SafeRedirect;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/** Luồng đăng nhập dùng chung: phiên mới, xác minh email, 2FA, chuyển hướng sau đăng nhập. */
trait LoginFlow
{
    /** Hủy phiên cũ (chống session fixation) nhưng giữ giỏ hàng của khách. */
    protected function freshSession(Request $request): void
    {
        $cart = $request->session()->get('cart', []);
        $request->session()->invalidate();
        $request->session()->put('cart', $cart);
    }

    /** Gửi mã xác minh email và đặt trạng thái chờ. */
    protected function startEmailVerification(Request $request, User $user, string $next = ''): void
    {
        $this->freshSession($request);
        $request->session()->put([
            'verify_uid' => $user->id,
            'verify_at' => time(),
            'pending_next' => $next,
        ]);

        try {
            $otpId = Otp::issue('verify_email', 'email', $user->email, $user->id);
            $request->session()->put('verify_otp', $otpId);
        } catch (OtpError $e) {
            $request->session()->flash('warning', $e->getMessage());
        }
    }

    protected function afterPasswordOk(Request $request, User $user, string $next): RedirectResponse
    {
        if ($user->has_mfa) {
            $this->freshSession($request);
            $request->session()->put([
                'mfa_uid' => $user->id,
                'mfa_at' => time(),
                'pending_next' => $next,
            ]);

            return redirect()->route('auth.login_2fa');
        }

        return $this->finishLogin($request, $user, $next);
    }

    protected function finishLogin(Request $request, User $user, string $next): RedirectResponse
    {
        $cart = $request->session()->get('cart', []);
        $request->session()->invalidate();
        $request->session()->put('cart', $cart);

        Auth::login($user);
        SessionGuard::start($request, $user);

        $user->forceFill(['last_login_at' => now()])->save();
        SecurityLog::event('login_success', null, $user->id);
        $request->session()->flash('success', 'Xin chào ' . $user->full_name . '!');

        return redirect($this->landingUrl($user, $next));
    }

    protected function landingUrl(User $user, string $next): string
    {
        if (SafeRedirect::ok($next)) {
            return $next;
        }

        return $user->is_admin ? route('admin.dashboard') : route('shop.home');
    }

    /** Người dùng đang chờ xác thực 2FA (còn hạn 10 phút) hoặc null. */
    protected function pendingMfaUser(Request $request): ?User
    {
        $uid = $request->session()->get('mfa_uid');
        $at = (int) $request->session()->get('mfa_at', 0);
        if (! $uid || time() - $at > 600) {
            return null;
        }

        return User::query()->find($uid);
    }
}
