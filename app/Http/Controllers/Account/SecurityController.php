<?php

namespace App\Http\Controllers\Account;

use App\Exceptions\OtpError;
use App\Http\Controllers\Controller;
use App\Http\Middleware\SessionGuard;
use App\Http\Requests\ChangePasswordRequest;
use App\Http\Requests\CodeRequest;
use App\Http\Requests\PasswordConfirmRequest;
use App\Models\User;
use App\Services\FieldCrypto;
use App\Services\Otp;
use App\Services\Passwords;
use App\Services\SecurityLog;
use App\Services\Totp;
use Endroid\QrCode\Writer\PngWriter;
use Endroid\QrCode\QrCode;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use PragmaRX\Google2FA\Google2FA;

final class SecurityController extends Controller
{
    private const CHANNELS = ['email', 'sms'];

    public function show(Request $request)
    {
        $user = $request->user();

        return view('account.security', [
            'user' => $user,
            'passkeys' => $user->passkeys()->get(),
            'emailMasked' => $this->maskedEmail($user->email),
            'phoneMasked' => $this->maskedPhone($user),
        ]);
    }

    public function changePasswordForm()
    {
        return view('account.change_password');
    }

    public function changePassword(ChangePasswordRequest $request)
    {
        $user = $request->user();
        $current = (string) $request->input('current_password');
        $new = (string) $request->input('password');

        if (! Passwords::verify($current, $user->password_hash)) {
            SecurityLog::event('password_change_failed', null, $user->id);

            return back()->with('danger', 'Mật khẩu hiện tại không đúng.');
        }
        if (Passwords::verify($new, $user->password_hash)) {
            return back()->with('warning', 'Mật khẩu mới phải khác mật khẩu hiện tại.');
        }

        $user->forceFill([
            'password_hash' => Passwords::hash($new),
            'password_changed_at' => now(),
            'session_version' => $user->session_version + 1,
        ])->save();

        // Phiên hiện tại vẫn hợp lệ; các phiên khác bị SessionGuard từ chối vì session_version đã đổi.
        $request->session()->put(SessionGuard::KEY_AUTH_SV, (int) $user->session_version);
        SecurityLog::event('password_changed', null, $user->id);

        return redirect()->route('account.security')
            ->with('success', 'Đổi mật khẩu thành công. Các thiết bị khác đã được đăng xuất.');
    }

    public function logoutAll(Request $request)
    {
        $user = $request->user();
        $user->forceFill(['session_version' => $user->session_version + 1])->save();
        SecurityLog::event('logout_all', null, $user->id);

        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('auth.login')->with('info', 'Đã đăng xuất khỏi tất cả thiết bị.');
    }

    public function totpSetup(Request $request)
    {
        $user = $request->user();
        if ($user->totp_enabled) {
            return redirect()->route('account.security');
        }

        $secret = (string) $request->session()->get('totp_setup_secret', '');
        if ($secret === '') {
            $secret = Totp::newSecret();
            $request->session()->put('totp_setup_secret', $secret);
        }

        return view('account.totp_setup', [
            'secret' => $secret,
            'pretty' => trim(chunk_split($secret, 4, ' ')),
            'qr' => $this->qrDataUri($this->provisioningUri($user, $secret)),
        ]);
    }

    public function totpConfirm(CodeRequest $request)
    {
        $user = $request->user();
        if ($user->totp_enabled) {
            return redirect()->route('account.security');
        }

        // Xác nhận lại mật khẩu: phiên bị chiếm không được tự gắn ứng dụng xác thực của kẻ tấn công rồi khóa chủ tài khoản.
        $request->validate(['password' => ['required', 'string', 'max:128']], ['password.required' => 'Vui lòng nhập mật khẩu.']);
        if (! Passwords::verify((string) $request->input('password'), $user->password_hash)) {
            SecurityLog::event('reauth_failed', null, $user->id);

            return back()->with('danger', 'Mật khẩu xác nhận không đúng.');
        }

        $secret = (string) $request->session()->get('totp_setup_secret', '');
        if ($secret === '') {
            return redirect()->route('account.totp_setup');
        }

        $window = (new Google2FA())->verifyKey($secret, (string) $request->input('code'), 1);
        if (! $window) {
            return back()->with('danger', 'Mã không đúng. Hãy kiểm tra đồng hồ điện thoại đang để chế độ tự động và thử lại.');
        }

        $user->forceFill([
            'totp_secret_enc' => FieldCrypto::encrypt($secret),
            'totp_enabled' => true,
            'totp_last_counter' => intdiv(time(), 30),
        ])->save();
        $request->session()->forget('totp_setup_secret');
        SecurityLog::event('2fa_enabled', 'totp', $user->id);

        return redirect()->route('account.security')->with('success', 'Đã bật xác thực 2 lớp bằng ứng dụng xác thực.');
    }

    public function totpDisable(PasswordConfirmRequest $request)
    {
        $user = $request->user();
        if (! Passwords::verify((string) $request->input('password'), $user->password_hash)) {
            SecurityLog::event('reauth_failed', null, $user->id);

            return back()->with('danger', 'Mật khẩu xác nhận không đúng.');
        }

        $user->forceFill([
            'totp_enabled' => false,
            'totp_secret_enc' => null,
            'totp_last_counter' => null,
        ])->save();
        SecurityLog::event('2fa_disabled', 'totp', $user->id);

        return redirect()->route('account.security')->with('warning', 'Đã tắt xác thực bằng ứng dụng.');
    }

    public function mfaChannelForm(Request $request, string $channel)
    {
        $user = $request->user();
        abort_unless(in_array($channel, self::CHANNELS, true), 404);

        $target = $this->channelTarget($user, $channel);
        if ($target === null) {
            return redirect()->route('account.profile')->with('warning', 'Bạn cần cập nhật số điện thoại trước.');
        }

        return view('account.mfa_channel', [
            'channel' => $channel,
            'label' => $this->channelLabel($channel),
            'masked' => $channel === 'email' ? $this->maskedEmail($user->email) : $this->maskedPhone($user),
        ]);
    }

    public function mfaChannelSend(Request $request, string $channel)
    {
        $user = $request->user();
        abort_unless(in_array($channel, self::CHANNELS, true), 404);

        $target = $this->channelTarget($user, $channel);
        if ($target === null) {
            return redirect()->route('account.profile')->with('warning', 'Bạn cần cập nhật số điện thoại trước.');
        }

        try {
            $otpId = Otp::issue('enable_mfa', $channel, $target, $user->id);
        } catch (OtpError $e) {
            return back()->with('warning', $e->getMessage());
        }

        $request->session()->put('enable_mfa_otp', ['channel' => $channel, 'id' => $otpId]);

        return back()->with('info', 'Đã gửi mã xác thực.');
    }

    public function mfaChannelConfirm(Request $request, string $channel)
    {
        $user = $request->user();
        abort_unless(in_array($channel, self::CHANNELS, true), 404);

        $request->validate(['code' => ['required', 'digits:6']], ['code.digits' => 'Mã xác thực gồm 6 chữ số.']);

        $pending = $request->session()->get('enable_mfa_otp');
        $target = $this->channelTarget($user, $channel);
        // Mã phải được gửi tới ĐÚNG email/SĐT hiện tại: đổi SĐT sau khi nhận mã thì mã cũ không bật được số mới.
        $valid = is_array($pending) && ($pending['channel'] ?? null) === $channel && $target !== null
            && Otp::verify((int) $pending['id'], (string) $request->input('code'), 'enable_mfa', $user->id, null, $target);

        if (! $valid) {
            return back()->with('danger', 'Mã không đúng hoặc đã hết hạn.');
        }

        $request->session()->forget('enable_mfa_otp');
        if ($channel === 'email') {
            $user->forceFill(['mfa_email' => true, 'email_verified' => true])->save();
            $message = 'Đã bật nhận mã đăng nhập qua email.';
        } else {
            $user->forceFill(['mfa_sms' => true, 'phone_verified' => true])->save();
            $message = 'Đã bật nhận mã đăng nhập qua tin nhắn ' . $this->channelLabel('sms') . '.';
        }
        SecurityLog::event('2fa_enabled', $channel, $user->id);

        return redirect()->route('account.security')->with('success', $message);
    }

    public function mfaChannelDisable(PasswordConfirmRequest $request, string $channel)
    {
        $user = $request->user();
        abort_unless(in_array($channel, self::CHANNELS, true), 404);

        if (! Passwords::verify((string) $request->input('password'), $user->password_hash)) {
            SecurityLog::event('reauth_failed', null, $user->id);

            return back()->with('danger', 'Mật khẩu xác nhận không đúng.');
        }

        $user->forceFill($channel === 'email' ? ['mfa_email' => false] : ['mfa_sms' => false])->save();
        SecurityLog::event('2fa_disabled', $channel, $user->id);

        $message = $channel === 'email'
            ? 'Đã tắt nhận mã đăng nhập qua email.'
            : 'Đã tắt nhận mã đăng nhập qua ' . $this->channelLabel('sms') . '.';

        return redirect()->route('account.security')->with('warning', $message);
    }

    public function passkeyRemove(PasswordConfirmRequest $request, int $cid)
    {
        $user = $request->user();
        $credential = $user->passkeys()->whereKey($cid)->first();
        abort_if($credential === null, 404);

        if (! Passwords::verify((string) $request->input('password'), $user->password_hash)) {
            SecurityLog::event('reauth_failed', null, $user->id);

            return back()->with('danger', 'Mật khẩu xác nhận không đúng.');
        }

        $credential->forceFill(['is_active' => false])->save();
        SecurityLog::event('passkey_removed', null, $user->id);

        return redirect()->route('account.security')->with('warning', 'Đã gỡ khóa bảo mật.');
    }

    /** Địa chỉ đích cho kênh 2FA, null nếu chưa có. */
    private function channelTarget(User $user, string $channel): ?string
    {
        if ($channel === 'email') {
            return $user->email ?: null;
        }

        $phone = FieldCrypto::decrypt($user->phone_enc);

        return $phone ?: null;
    }

    private function channelLabel(string $channel): string
    {
        if ($channel === 'email') {
            return 'email';
        }

        return config('security.phone_otp_channel') === 'whatsapp' ? 'WhatsApp' : 'tin nhắn SMS';
    }

    private function provisioningUri(User $user, string $secret): string
    {
        $issuer = (string) config('security.shop.name', 'SecurePC');
        $label = rawurlencode($issuer . ':' . $user->email);

        return 'otpauth://totp/' . $label . '?secret=' . $secret
            . '&issuer=' . rawurlencode($issuer) . '&algorithm=SHA1&digits=6&period=30';
    }

    private function qrDataUri(string $data): string
    {
        return (new PngWriter())->write(new QrCode($data, size: 200))->getDataUri();
    }

    private function maskedEmail(string $email): string
    {
        [$local, $domain] = array_pad(explode('@', $email, 2), 2, '');

        return substr($local, 0, 1) . '***@' . $domain;
    }

    private function maskedPhone(User $user): string
    {
        $phone = (string) FieldCrypto::decrypt($user->phone_enc);

        return $phone === '' ? '' : str_repeat('*', max(0, strlen($phone) - 3)) . substr($phone, -3);
    }
}
