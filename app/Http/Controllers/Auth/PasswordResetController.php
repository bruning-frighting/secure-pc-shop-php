<?php

namespace App\Http\Controllers\Auth;

use App\Exceptions\DecryptionFailed;
use App\Exceptions\DeliveryError;
use App\Exceptions\OtpError;
use App\Http\Controllers\Controller;
use App\Http\Requests\CodeRequest;
use App\Http\Requests\ForgotPasswordRequest;
use App\Http\Requests\ResetPasswordRequest;
use App\Models\OtpCode;
use App\Models\User;
use App\Services\FieldCrypto;
use App\Services\Notify;
use App\Services\Otp;
use App\Services\Passwords;
use App\Services\SecurityLog;
use App\Support\Address;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

final class PasswordResetController extends Controller
{
    private const RESET_KEYS = ['reset_target', 'reset_channel', 'reset_at', 'reset_otp', 'reset_uid', 'reset_email_hint'];
    private const RESET_TTL = 600;

    /** Giới hạn đoán mã THEO TÀI KHOẢN (không phụ thuộc IP): quá số lần sai thì khóa đặt lại mật khẩu 1 giờ. */
    private const MAX_CODE_FAILURES = 10;
    private const LOCK_SECONDS = 3600;

    /** Thông báo chung cho mọi trường hợp, không cho biết tài khoản có tồn tại hay không. */
    private const SENT_MESSAGE = 'Nếu thông tin bạn nhập khớp với một tài khoản, mã đặt lại mật khẩu đã được gửi tới đó.';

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
            // Email người dùng tự nhập (có hay không có tài khoản đều lưu): luật "mật khẩu không chứa tên email"
            // dùng giá trị này, nên phản hồi kiểm tra mật khẩu không lộ tài khoản có tồn tại hay không.
            'reset_email_hint' => $isEmail ? $target : '',
        ]);

        $sendable = $user && $user->is_active && ($channel === 'email' || $user->phone_verified)
            && ! $this->resetLocked($user);

        // Mọi nhánh trả về CÙNG một phản hồi; email/SMS được gửi sau khi phản hồi đã đi (deferSend) nên thời gian
        // phản hồi cũng không cho biết tài khoản có tồn tại. Lỗi gửi / gửi lại quá nhanh chỉ ghi nhật ký.
        if ($sendable) {
            try {
                $otpTarget = $channel === 'email' ? $user->email : FieldCrypto::decrypt($user->phone_enc);
                $otpId = Otp::issue('reset_password', $channel, (string) $otpTarget, $user->id, null, deferSend: true);
                $request->session()->put(['reset_otp' => $otpId, 'reset_uid' => $user->id]);
                SecurityLog::event('password_reset_requested', $channel, $user->id);
            } catch (OtpError) {
                // Yêu cầu lại trong thời gian chờ: giữ mã đang có nếu là cùng tài khoản, không báo gì khác ra ngoài.
                if ((int) $request->session()->get('reset_uid', 0) !== $user->id) {
                    $request->session()->forget(['reset_otp', 'reset_uid']);
                }
                SecurityLog::event('password_reset_throttled', $channel, $user->id);
            } catch (DecryptionFailed) {
                $request->session()->forget(['reset_otp', 'reset_uid']);
                SecurityLog::event('field_tamper', 'user='.$user->id.' phone', $user->id);
            }
        } else {
            $request->session()->forget(['reset_otp', 'reset_uid']);
            SecurityLog::event('password_reset_unknown', $channel, $user?->id);
        }

        return redirect()->route('auth.reset_password')->with('info', self::SENT_MESSAGE);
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

        $locked = $user !== null && $this->resetLocked($user);
        if (! $user || $locked || $otpId <= 0 || ! Otp::verify($otpId, (string) $request->input('code'), 'reset_password', $user->id)) {
            if ($user !== null && ! $locked) {
                $this->recordResetFailure($user);
            }
            SecurityLog::event('password_reset_bad_code', null, $user?->id);

            // Không đưa mật khẩu mới / mã vào session (withInput chỉ giữ dữ liệu vô hại).
            return back()->withInput($request->except(['password', 'confirm', 'code']))
                ->with('danger', 'Mã không đúng hoặc đã hết hạn.');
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

        Cache::forget($this->failKey($user));
        SecurityLog::event('password_reset_done', $channel, $user->id);
        $request->session()->forget(self::RESET_KEYS);

        return redirect()->route('auth.login')
            ->with('success', 'Đặt lại mật khẩu thành công. Vui lòng đăng nhập bằng mật khẩu mới.');
    }

    private function failKey(User $user): string
    {
        return 'pwreset-fail:'.$user->id;
    }

    private function lockKey(User $user): string
    {
        return 'pwreset-lock:'.$user->id;
    }

    private function resetLocked(User $user): bool
    {
        return Cache::has($this->lockKey($user));
    }

    /** Đếm số lần sai mã theo tài khoản trong 1 giờ; đủ ngưỡng thì khóa đặt lại mật khẩu và hủy mã đang chờ. */
    private function recordResetFailure(User $user): void
    {
        Cache::add($this->failKey($user), 0, self::LOCK_SECONDS);
        $failures = (int) Cache::increment($this->failKey($user));
        if ($failures >= self::MAX_CODE_FAILURES) {
            Cache::put($this->lockKey($user), true, self::LOCK_SECONDS);
            Cache::forget($this->failKey($user));
            OtpCode::query()->where('user_id', $user->id)->where('purpose', 'reset_password')
                ->whereNull('consumed_at')->update(['consumed_at' => now()]);
            SecurityLog::event('password_reset_locked', null, $user->id);
            // Khóa này ai cũng kích hoạt được (đánh đổi có chủ đích: chống đoán mã > tiện lợi), nên báo chủ tài khoản
            // biết lý do không nhận được mã và rằng mật khẩu hiện tại vẫn đăng nhập bình thường.
            try {
                Notify::sendEmail($user->email, 'Tạm khóa đặt lại mật khẩu',
                    'Có người đã nhập sai mã đặt lại mật khẩu tài khoản '.config('app.name').' của bạn nhiều lần. '
                    .'Để chống đoán mã, chức năng Quên mật khẩu của tài khoản này tạm khóa '.intdiv(self::LOCK_SECONDS, 60).' phút. '
                    .'Mật khẩu hiện tại của bạn KHÔNG bị đổi và vẫn đăng nhập được. Nếu không phải bạn, hãy bật xác thực 2 lớp.');
            } catch (DeliveryError) {
                // Đã ghi ở kênh security trong Notify.
            }
        }
    }

    private function hasPending(Request $request): bool
    {
        $at = (int) $request->session()->get('reset_at', 0);

        return $request->session()->has('reset_target') && time() - $at <= self::RESET_TTL;
    }
}
