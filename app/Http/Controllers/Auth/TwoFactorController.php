<?php

namespace App\Http\Controllers\Auth;

use App\Exceptions\OtpError;
use App\Http\Controllers\Auth\Concerns\LoginFlow;
use App\Http\Controllers\Controller;
use App\Http\Requests\CodeRequest;
use App\Models\User;
use App\Services\FieldCrypto;
use App\Services\Otp;
use App\Services\SecurityLog;
use App\Services\Totp;
use Illuminate\Http\Request;

final class TwoFactorController extends Controller
{
    use LoginFlow;

    private const METHOD_LABELS = [
        'passkey' => 'Khóa bảo mật / passkey',
        'totp' => 'Ứng dụng xác thực',
        'sms' => 'Mã qua tin nhắn SMS',
        'email' => 'Mã qua email',
    ];

    private const LOCKED_MESSAGE = 'Nhập sai mã quá nhiều lần. Vui lòng đăng nhập lại.';

    public function show(Request $request)
    {
        $user = $this->pendingMfaUser($request);
        if (! $user) {
            return $this->expired($request);
        }
        if (Totp::isLocked($user)) {
            return $this->locked($request);
        }

        $method = $this->resolveMethod($request, $user);
        $request->session()->put('mfa_method', $method);

        return view('auth.twofa_verify', [
            'methods' => $user->mfa_methods,
            'labels' => self::METHOD_LABELS,
            'method' => $method,
            'targets' => $this->targets($user),
            'otpSent' => $request->session()->get('mfa_otp_for') === $method,
        ]);
    }

    /** @return array<string,string> kênh OTP => đích đã che */
    private function targets(User $user): array
    {
        $phone = (string) FieldCrypto::decrypt($user->phone_enc);

        return [
            'email' => SecurityLog::mask($user->email),
            'sms' => $phone === '' ? '' : str_repeat('*', max(0, strlen($phone) - 3)) . substr($phone, -3),
        ];
    }

    public function verify(CodeRequest $request)
    {
        $user = $this->pendingMfaUser($request);
        if (! $user) {
            return $this->expired($request);
        }
        if (Totp::isLocked($user)) {
            return $this->locked($request);
        }

        $method = $this->resolveMethod($request, $user);
        $code = (string) $request->input('code');

        if ($method === 'passkey') {
            return back()->with('warning', 'Vui lòng dùng khóa bảo mật để xác thực.');
        }

        if ($method === 'totp') {
            $ok = Totp::verify($user, $code);
            $failMessage = 'Mã xác thực không đúng.';
        } else {
            $otpId = (int) $request->session()->get('mfa_otp', 0);
            $ok = $otpId > 0 && $request->session()->get('mfa_otp_for') === $method
                && Otp::verify($otpId, $code, 'login_2fa', $user->id);
            $failMessage = 'Mã không đúng hoặc đã hết hạn.';
        }

        if (! $ok) {
            Totp::recordFailure($user);
            SecurityLog::event('2fa_failed', $method, $user->id);
            if (Totp::isLocked($user)) {
                return $this->locked($request);
            }

            return back()->with('danger', $failMessage);
        }

        SecurityLog::event('2fa_success', $method, $user->id);
        Totp::clearFailures($user);
        $next = (string) $request->session()->get('pending_next', '');
        $request->session()->forget(['mfa_uid', 'mfa_at', 'mfa_method', 'mfa_otp', 'mfa_otp_for', 'pending_next']);

        return $this->finishLogin($request, $user, $next);
    }

    /** Gửi mã 2FA qua SMS hoặc email. */
    public function send(Request $request)
    {
        $user = $this->pendingMfaUser($request);
        if (! $user) {
            return $this->expired($request);
        }

        $method = (string) $request->input('method', '');
        if (! in_array($method, ['sms', 'email'], true) || ! in_array($method, $user->mfa_methods, true)) {
            return redirect()->route('auth.login_2fa')->with('warning', 'Phương thức xác thực không hợp lệ.');
        }

        $target = $method === 'email' ? $user->email : FieldCrypto::decrypt($user->phone_enc);
        $channel = $method === 'email' ? 'email' : 'sms';

        try {
            $otpId = Otp::issue('login_2fa', $channel, (string) $target, $user->id);
        } catch (OtpError $e) {
            return redirect()->route('auth.login_2fa', ['cach' => $method])->with('warning', $e->getMessage());
        }

        $request->session()->put(['mfa_otp' => $otpId, 'mfa_otp_for' => $method, 'mfa_method' => $method]);

        return redirect()->route('auth.login_2fa', ['cach' => $method])
            ->with('info', 'Đã gửi mã xác thực. Mã có hiệu lực trong 5 phút.');
    }

    private function resolveMethod(Request $request, User $user): string
    {
        $methods = $user->mfa_methods;
        $requested = (string) $request->input('cach', $request->query('cach', ''));
        if (in_array($requested, $methods, true)) {
            return $requested;
        }
        $saved = (string) $request->session()->get('mfa_method', '');
        if (in_array($saved, $methods, true)) {
            return $saved;
        }

        return $methods[0] ?? 'totp';
    }

    private function expired(Request $request)
    {
        $request->session()->forget(['mfa_uid', 'mfa_at', 'mfa_method', 'mfa_otp', 'mfa_otp_for', 'pending_next']);

        return redirect()->route('auth.login')->with('warning', 'Phiên xác thực đã hết hạn, vui lòng đăng nhập lại.');
    }

    private function locked(Request $request)
    {
        $request->session()->forget(['mfa_uid', 'mfa_at', 'mfa_method', 'mfa_otp', 'mfa_otp_for', 'pending_next']);

        return redirect()->route('auth.login')->with('danger', self::LOCKED_MESSAGE);
    }
}
