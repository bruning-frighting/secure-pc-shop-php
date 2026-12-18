<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Auth\Concerns\LoginFlow;
use App\Http\Controllers\Controller;
use App\Http\Requests\CodeRequest;
use App\Http\Requests\RegisterRequest;
use App\Models\User;
use App\Services\FieldCrypto;
use App\Services\Otp;
use App\Services\Passwords;
use App\Services\SecurityLog;
use App\Support\Address;
use Illuminate\Http\Request;

final class RegisterController extends Controller
{
    use LoginFlow;

    private const VERIFY_TTL = 600;

    public function show(Request $request)
    {
        if ($request->user()) {
            return redirect()->route('shop.home');
        }

        return view('auth.register');
    }

    public function store(RegisterRequest $request)
    {
        if ($request->user()) {
            return redirect()->route('shop.home');
        }

        $email = mb_strtolower(trim((string) $request->input('email')));
        $phone = Address::normalizePhone((string) $request->input('phone'));
        $phoneHash = FieldCrypto::phoneHash($phone);

        $duplicate = User::query()
            ->where('email', $email)
            ->orWhere('phone_hash', $phoneHash)
            ->exists();

        if ($duplicate) {
            Passwords::dummyVerify();

            return back()->withInput($request->except(['password', 'confirm']))->with(
                'warning',
                'Email hoặc số điện thoại đã được dùng cho một tài khoản khác. Vui lòng đăng nhập hoặc dùng chức năng Quên mật khẩu.'
            );
        }

        $user = new User();
        $user->forceFill([
            'email' => $email,
            'email_verified' => false,
            'password_hash' => Passwords::hash((string) $request->input('password')),
            'full_name' => trim((string) $request->input('full_name')),
            'phone_enc' => FieldCrypto::encrypt($phone),
            'phone_hash' => $phoneHash,
            'phone_verified' => false,
            'role' => 'customer',
            'is_active' => true,
            'failed_logins' => 0,
            'totp_enabled' => false,
            'mfa_email' => false,
            'mfa_sms' => false,
            'session_version' => 1,
            'password_changed_at' => now(),
        ])->save();

        $this->startEmailVerification($request, $user);

        return redirect()->route('auth.verify_email');
    }

    public function verifyForm(Request $request)
    {
        if ($this->verifyExpired($request)) {
            return redirect()->route('auth.login')->with('warning', 'Phiên xác minh đã hết hạn, vui lòng đăng nhập lại.');
        }

        return view('auth.verify_email', ['email' => $this->verifyUser($request)?->email]);
    }

    public function verify(CodeRequest $request)
    {
        if ($this->verifyExpired($request)) {
            return redirect()->route('auth.login')->with('warning', 'Phiên xác minh đã hết hạn, vui lòng đăng nhập lại.');
        }

        $user = $this->verifyUser($request);
        $otpId = (int) $request->session()->get('verify_otp', 0);

        if ($user && $otpId && Otp::verify($otpId, (string) $request->input('code'), 'verify_email', $user->id)) {
            $user->forceFill(['email_verified' => true])->save();
            SecurityLog::event('email_verified', null, $user->id);
            $next = (string) $request->session()->get('pending_next', '');
            $request->session()->forget(['verify_uid', 'verify_at', 'verify_otp', 'pending_next']);
            $request->session()->flash('success', 'Đã xác minh email thành công.');

            return $this->afterPasswordOk($request, $user, $next);
        }

        SecurityLog::event('email_verify_failed', null, $user?->id);

        return back()->with('danger', 'Mã xác minh không đúng hoặc đã hết hạn.');
    }

    public function resend(Request $request)
    {
        $user = $this->verifyUser($request);
        if (! $user || $this->verifyExpired($request)) {
            return redirect()->route('auth.login')->with('warning', 'Phiên xác minh đã hết hạn, vui lòng đăng nhập lại.');
        }

        $this->startEmailVerification($request, $user, (string) $request->session()->get('pending_next', ''));

        return redirect()->route('auth.verify_email')->with('info', 'Đã gửi mã mới tới email của bạn.');
    }

    private function verifyUser(Request $request): ?User
    {
        $uid = $request->session()->get('verify_uid');

        return $uid ? User::query()->find($uid) : null;
    }

    private function verifyExpired(Request $request): bool
    {
        $at = (int) $request->session()->get('verify_at', 0);

        return ! $request->session()->has('verify_uid') || time() - $at > self::VERIFY_TTL;
    }
}
