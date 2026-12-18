<?php

namespace App\Http\Controllers\Auth;

use App\Exceptions\OtpError;
use App\Http\Controllers\Controller;
use App\Http\Requests\CodeRequest;
use App\Http\Requests\ForgotPasswordRequest;
use App\Http\Requests\ResetPasswordRequest;
use App\Models\User;
use App\Services\FieldCrypto;
use App\Services\Otp;
use App\Services\Passwords;
use App\Services\SecurityLog;
use App\Support\Address;
use Illuminate\Http\Request;

final class PasswordResetController extends Controller
{
    private const RESET_KEYS = ['reset_target', 'reset_channel', 'reset_at', 'reset_otp', 'reset_uid'];
    private const RESET_TTL = 600;

    public function showForgot(Request $request)
    {
        return view('auth.forgot');
    }

    /**
     * Luôn chuyển sang bước nhập mã để không lộ tài khoản có tồn tại hay không.
     * SMS chỉ gửi khi số đã xác minh (F5).
     */
    public function forgot(ForgotPasswordRequest $request)
    {
        $identifier = trim((string) $request->input('identifier'));
        $isEmail = str_contains($identifier, '@');

        if (! $isEmail && ! Address::isValidMobile($identifier)) {
            return back()->withInput()->with('danger', 'Vui lòng nhập email hoặc số điện thoại di động hợp lệ.');
        }

        $channel = $isEmail ? 'email' : 'sms';
        $target = $isEmail ? mb_strtolower($identifier) : Address::normalizePhone($identifier);

        $user = $isEmail
            ? User::query()->where('email', $target)->first()
            : User::query()->where('phone_hash', FieldCrypto::phoneHash($target))->first();

        $request->session()->put([
            'reset_target' => $isEmail ? SecurityLog::mask($target) : substr($target, 0, 3) . '******' . substr($target, -2),
            'reset_channel' => $channel,
            'reset_at' => time(),
        ]);

        $sendable = $user && $user->is_active && ($channel === 'email' || $user->phone_verified);

        if ($sendable) {
            try {
                $otpTarget = $channel === 'email' ? $user->email : FieldCrypto::decrypt($user->phone_enc);
                $otpId = Otp::issue('reset_password', $channel, (string) $otpTarget, $user->id);
                $request->session()->put(['reset_otp' => $otpId, 'reset_uid' => $user->id]);
                SecurityLog::event('password_reset_requested', $channel, $user->id);
            } catch (OtpError $e) {
                return redirect()->route('auth.reset_password')->with('warning', $e->getMessage());
            }
        } else {
            SecurityLog::event('password_reset_unknown', $channel);
        }

        return redirect()->route('auth.reset_password');
    }

    public function showReset(Request $request)
    {
        if (! $this->hasPending($request)) {
            return redirect()->route('auth.forgot_password')
                ->with('info', 'Vui lòng nhập email hoặc số điện thoại để nhận mã đặt lại mật khẩu.');
        }

        return view('auth.reset', [
            'target' => $request->session()->get('reset_target'),
            'channel' => $request->session()->get('reset_channel'),
        ]);
    }

    public function reset(ResetPasswordRequest $request)
    {
        if (! $this->hasPending($request)) {
            return redirect()->route('auth.forgot_password')
                ->with('info', 'Vui lòng nhập email hoặc số điện thoại để nhận mã đặt lại mật khẩu.');
        }

        $user = User::query()->find($request->session()->get('reset_uid'));
        $otpId = (int) $request->session()->get('reset_otp', 0);

        if (! $user || $otpId <= 0 || ! Otp::verify($otpId, (string) $request->input('code'), 'reset_password', $user->id)) {
            SecurityLog::event('password_reset_bad_code', null, $user?->id);

            return back()->withInput()->with('danger', 'Mã không đúng hoặc đã hết hạn.');
        }

        $channel = (string) $request->session()->get('reset_channel');
        $attrs = [
            'password_hash' => Passwords::hash((string) $request->input('password')),
            'password_changed_at' => now(),
            'session_version' => $user->session_version + 1,
            'failed_logins' => 0,
            'locked_until' => null,
        ];
        if ($channel === 'email') {
            $attrs['email_verified'] = true;
        }
        $user->forceFill($attrs)->save();

        SecurityLog::event('password_reset', $channel, $user->id);
        $request->session()->forget(self::RESET_KEYS);

        return redirect()->route('auth.login')
            ->with('success', 'Đặt lại mật khẩu thành công. Vui lòng đăng nhập bằng mật khẩu mới.');
    }

    private function hasPending(Request $request): bool
    {
        $at = (int) $request->session()->get('reset_at', 0);

        return $request->session()->has('reset_target') && time() - $at <= self::RESET_TTL;
    }
}
