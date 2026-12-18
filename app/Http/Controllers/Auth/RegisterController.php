<?php

namespace App\Http\Controllers\Auth;

use App\Exceptions\DeliveryError;
use App\Http\Controllers\Auth\Concerns\LoginFlow;
use App\Http\Controllers\Controller;
use App\Http\Requests\CodeRequest;
use App\Http\Requests\RegisterRequest;
use App\Models\User;
use App\Services\FieldCrypto;
use App\Services\Notify;
use App\Services\Otp;
use App\Services\Passwords;
use App\Services\SecurityLog;
use App\Support\Address;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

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

        $existing = User::query()
            ->where('email', $email)
            ->orWhere('phone_hash', $phoneHash)
            ->first();

        if ($existing !== null) {
            // A07 chống dò tài khoản: trả lời GIỐNG HỆT đăng ký mới (sang bước nhập mã), không nói email/SĐT đã tồn tại.
            // Chủ tài khoản thật nhận email thông báo thay cho mã xác minh.
            Passwords::dummyVerify();
            $this->startDecoyVerification($request, $email);
            $this->notifyExistingOwner($existing);
            SecurityLog::event('register_duplicate', SecurityLog::mask($email), $existing->id);

            return redirect()->route('auth.verify_email');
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

        SecurityLog::event('register', SecurityLog::mask($email), $user->id);
        $this->startEmailVerification($request, $user);

        return redirect()->route('auth.verify_email');
    }

    /** Trạng thái chờ xác minh "giả": giống hệt trạng thái thật nhưng không gắn với tài khoản nào. */
    private function startDecoyVerification(Request $request, string $email): void
    {
        $this->freshSession($request);
        $request->session()->put([
            'verify_uid' => 0,
            'verify_at' => time(),
            'verify_decoy_email' => $email,
            'verify_decoy_sent_at' => time(),
            'pending_next' => '',
        ]);
    }

    /** Báo cho chủ tài khoản có người vừa đăng ký bằng email/SĐT của họ. Lỗi gửi thư không được làm lộ gì ra ngoài. */
    private function notifyExistingOwner(User $owner): void
    {
        // Tối đa 1 thư/giờ cho mỗi tài khoản, để không dùng được chức năng này làm ngập hộp thư người khác.
        if (! Cache::add('register-dup-notice:'.$owner->id, 1, 3600)) {
            return;
        }
        try {
            Notify::sendEmail(
                $owner->email,
                'Có người vừa đăng ký bằng thông tin của bạn',
                'Ai đó vừa dùng email hoặc số điện thoại của bạn để đăng ký tài khoản mới tại '.config('app.name').'. '
                .'Tài khoản của bạn vẫn an toàn và không có gì thay đổi. Nếu đó là bạn, hãy đăng nhập hoặc dùng chức năng '
                .'Quên mật khẩu. Nếu không phải bạn, bạn có thể bỏ qua email này.'
            );
        } catch (DeliveryError) {
            // Đã ghi ở kênh security trong Notify; người đăng ký không được biết khác biệt.
        }
    }

    public function verifyForm(Request $request)
    {
        if ($this->verifyExpired($request)) {
            return redirect()->route('auth.login')->with('warning', 'Phiên xác minh đã hết hạn, vui lòng đăng nhập lại.');
        }

        return view('auth.verify_email', [
            'email' => $this->verifyUser($request)?->email ?? (string) $request->session()->get('verify_decoy_email', ''),
        ]);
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
        if ($this->verifyExpired($request)) {
            return redirect()->route('auth.login')->with('warning', 'Phiên xác minh đã hết hạn, vui lòng đăng nhập lại.');
        }
        $user = $this->verifyUser($request);
        if (! $user) {
            // Phiên "giả" của đăng ký trùng: phản hồi như gửi lại thật (kể cả cảnh báo "đợi" khi bấm quá nhanh), không gửi gì.
            $sentAt = (int) $request->session()->get('verify_decoy_sent_at', 0);
            if (time() - $sentAt < (int) config('security.otp_resend_seconds')) {
                $request->session()->flash('warning', Otp::RESEND_WAIT_MESSAGE);
            } else {
                $request->session()->put('verify_decoy_sent_at', time());
            }

            return redirect()->route('auth.verify_email')->with('info', 'Đã gửi mã mới tới email của bạn.');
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
