<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\DeliveryError;
use App\Exceptions\OtpError;
use App\Models\OtpCode;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use RuntimeException;

use function Illuminate\Support\defer;

/**
 * Mã OTP một lần. Chỉ lưu HMAC: code_hash ràng buộc (id, purpose, user_id, ref, mã) và target_hash cho đích nhận.
 * Khóa HMAC là OTP_HMAC_KEY riêng (N3), không dùng chung APP_KEY/SECRET_KEY.
 */
final class Otp
{
    public const RESEND_WAIT_MESSAGE = 'Vui lòng đợi một chút trước khi yêu cầu mã mới.';

    public const PURPOSES = [
        'verify_email', 'verify_phone', 'reset_password', 'login_2fa', 'enable_mfa', 'order_lookup',
    ];

    private const PURPOSE_LABEL = [
        'verify_email' => 'xác minh email',
        'verify_phone' => 'xác minh số điện thoại',
        'reset_password' => 'đặt lại mật khẩu',
        'login_2fa' => 'đăng nhập',
        'enable_mfa' => 'bật xác thực hai lớp',
        'order_lookup' => 'tra cứu đơn hàng',
    ];

    /**
     * Phát hành mã mới, vô hiệu mã cũ cùng mục đích/đích, rồi gửi. Trả về id bản ghi OTP.
     * $deferSend = true: gửi SAU khi đã trả phản hồi cho trình duyệt (dùng cho luồng không được lộ tài khoản có
     * tồn tại hay không, vd quên mật khẩu: thời gian gửi email/SMS không còn nằm trong thời gian phản hồi).
     */
    public static function issue(string $purpose, string $channel, string $target, ?int $userId, ?string $ref = null, bool $deferSend = false): int
    {
        if (! in_array($purpose, self::PURPOSES, true) || ! in_array($channel, ['email', 'sms'], true)) {
            throw new InvalidArgumentException('Mục đích hoặc kênh OTP không hợp lệ.');
        }

        $targetHash = self::targetHash($target);
        $resend = (int) config('security.otp_resend_seconds');
        $last = OtpCode::query()->where('purpose', $purpose)->where('target_hash', $targetHash)
            ->orderByDesc('id')->first();
        if ($last !== null && $last->created_at->diffInSeconds(now()) < $resend) {
            throw new OtpError(self::RESEND_WAIT_MESSAGE);
        }

        $code = (string) random_int(100000, 999999);
        $otpId = DB::transaction(function () use ($purpose, $channel, $targetHash, $userId, $ref, $code): int {
            OtpCode::query()->where('purpose', $purpose)->where('target_hash', $targetHash)
                ->whereNull('consumed_at')->update(['consumed_at' => now()]);

            $otp = OtpCode::query()->create([
                'user_id' => $userId,
                'purpose' => $purpose,
                'channel' => $channel,
                'target_hash' => $targetHash,
                'ref' => $ref,
                'code_hash' => str_repeat('0', 64),
                'attempts' => 0,
                'expires_at' => now()->addMinutes((int) config('security.otp_ttl_minutes')),
                'created_at' => now(),
            ]);
            $otp->code_hash = self::codeHash((int) $otp->id, $purpose, $userId, $ref, $code);
            $otp->save();

            return (int) $otp->id;
        });

        if ($deferSend) {
            defer(function () use ($channel, $target, $purpose, $code, $otpId): void {
                try {
                    self::send($channel, $target, $purpose, $code);
                } catch (DeliveryError) {
                    OtpCode::query()->whereKey($otpId)->update(['consumed_at' => now()]);
                }
            });

            return $otpId;
        }

        try {
            self::send($channel, $target, $purpose, $code);
        } catch (DeliveryError) {
            OtpCode::query()->whereKey($otpId)->update(['consumed_at' => now()]);
            throw new OtpError('Không gửi được mã xác thực, vui lòng thử lại sau.');
        }

        return $otpId;
    }

    /**
     * Kiểm tra mã. Đúng user, đúng mục đích, đúng ref, chưa dùng, còn hạn, trong giới hạn số lần thử.
     * $target (nếu có): mã phải được gửi tới ĐÚNG đích này. Dùng khi mã chứng minh quyền sở hữu một email/SĐT
     * (xác minh SĐT, bật 2FA qua SMS/email): đổi SĐT sau khi nhận mã thì mã cũ không xác minh được số mới.
     * Mã đúng bị đánh dấu đã dùng ngay (dùng một lần).
     */
    public static function verify(int $otpId, string $code, string $purpose, ?int $userId = null, ?string $ref = null, ?string $target = null): bool
    {
        $code = trim($code);
        if (! preg_match('/^\d{6}$/', $code)) {
            return false;
        }

        return DB::transaction(function () use ($otpId, $code, $purpose, $userId, $ref, $target): bool {
            $rec = OtpCode::query()->whereKey($otpId)->lockForUpdate()->first();
            if ($rec === null || $rec->consumed_at !== null || $rec->expires_at->isPast()) {
                return false;
            }
            if ($rec->purpose !== $purpose || $rec->user_id !== $userId || $rec->ref !== $ref) {
                return false;
            }
            if ($target !== null && ! hash_equals((string) $rec->target_hash, self::targetHash($target))) {
                return false;
            }

            $max = (int) config('security.otp_max_attempts');
            if ($rec->attempts >= $max) {
                $rec->consumed_at = now();
                $rec->save();

                return false;
            }

            $expected = self::codeHash((int) $rec->id, $purpose, $userId, $ref, $code);
            if (hash_equals((string) $rec->code_hash, $expected)) {
                $rec->consumed_at = now();
                $rec->save();

                return true;
            }

            $rec->attempts = $rec->attempts + 1;
            if ($rec->attempts >= $max) {
                $rec->consumed_at = now();
            }
            $rec->save();

            return false;
        });
    }

    public static function targetHash(string $target): string
    {
        return hash_hmac('sha256', mb_strtolower(trim($target)), self::key());
    }

    private static function codeHash(int $otpId, string $purpose, ?int $userId, ?string $ref, string $code): string
    {
        $message = implode('|', [$otpId, $purpose, (string) ($userId ?? ''), (string) ($ref ?? ''), $code]);

        return hash_hmac('sha256', $message, self::key());
    }

    private static function send(string $channel, string $target, string $purpose, string $code): void
    {
        $ttl = (int) config('security.otp_ttl_minutes');
        $label = self::PURPOSE_LABEL[$purpose];
        $text = "Mã xác thực {$label} của bạn là: {$code}. Mã có hiệu lực trong {$ttl} phút. "
            .'Tuyệt đối không chia sẻ mã này cho bất kỳ ai.';

        if ($channel === 'email') {
            Notify::sendEmail($target, 'Mã xác thực '.$label, $text);

            return;
        }
        Notify::sendSms($target, $text);
    }

    private static function key(): string
    {
        $key = (string) config('security.otp_hmac_key');
        if (strlen($key) < 32) {
            throw new RuntimeException('OTP_HMAC_KEY phải có ít nhất 32 ký tự.');
        }

        return $key;
    }
}
