<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\DeliveryError;
use App\Support\Address;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Mail\Message;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Gửi email (SMTP) và SMS/WhatsApp (Twilio). Không cấu hình ở môi trường dev: nội dung được ghi ra log.
 * Ở production: không cấu hình hoặc lỗi gửi -> DeliveryError, mã KHÔNG bao giờ ghi ra log (F1).
 */
final class Notify
{
    /** Hộp thư giả lập, CHỈ ghi khi APP_ENV=testing để test đọc được mã OTP. */
    public static array $outbox = [];

    private const TWILIO_HINTS = [
        20003 => 'Sai TWILIO_ACCOUNT_SID hoặc TWILIO_AUTH_TOKEN',
        21211 => 'Số điện thoại người nhận không hợp lệ',
        21408 => 'Tài khoản chưa được phép gửi SMS tới quốc gia này (Geo permissions)',
        21606 => 'Số gửi (From) không thuộc tài khoản hoặc không gửi được kênh này',
        21608 => 'Tài khoản dùng thử chỉ gửi được tới số đã xác minh trên Twilio',
        63007 => 'Không tìm thấy kênh WhatsApp cho số gửi: kiểm tra TWILIO_WHATSAPP_FROM',
        63015 => "Số nhận chưa tham gia WhatsApp Sandbox: gửi 'join <mã>' tới số sandbox",
        63016 => 'Quá 24 giờ kể từ tin nhắn cuối của khách: nhắn lại cho số sandbox rồi thử lại',
    ];

    public static function sendEmail(string $to, string $subject, string $text, ?string $html = null): void
    {
        $smtp = config('mail.mailers.smtp');
        if (empty($smtp['host']) || empty($smtp['username']) || empty($smtp['password'])) {
            self::devPrint('EMAIL', $to, $subject, $text);

            return;
        }

        try {
            if ($html === null) {
                Mail::raw($text, fn (Message $m) => $m->to($to)->subject($subject));
            } else {
                Mail::html($html, function (Message $m) use ($to, $subject, $text): void {
                    $m->to($to)->subject($subject);
                    $m->getSymfonyMessage()->text($text);
                });
            }
        } catch (Throwable $e) {
            Log::channel('security')->error('Gửi email thất bại: '.$e::class);
            throw new DeliveryError('Không gửi được email', 0, $e);
        }
    }

    public static function sendSms(string $phone, string $text): void
    {
        $sid = (string) config('security.twilio.account_sid');
        $token = (string) config('security.twilio.auth_token');
        $to = self::toE164Vn($phone);

        if (self::phoneChannel() === 'whatsapp') {
            $sender = (string) config('security.twilio.whatsapp_from');
            if ($sid === '' || $token === '' || $sender === '') {
                self::devPrint('WHATSAPP', $phone, '', $text);

                return;
            }
            self::deliver('WhatsApp', $phone, self::withPrefix($to, 'whatsapp:'), self::withPrefix($sender, 'whatsapp:'), $text);

            return;
        }

        $sender = (string) config('security.twilio.from');
        if ($sid === '' || $token === '' || $sender === '') {
            self::devPrint('SMS', $phone, '', $text);

            return;
        }
        self::deliver('SMS', $phone, $to, $sender, $text);
    }

    /** Kênh gửi mã tới SĐT: 'whatsapp' hoặc 'sms' (auto: WhatsApp nếu đã cấu hình số WhatsApp). */
    public static function phoneChannel(): string
    {
        $channel = (string) config('security.phone_otp_channel');
        if ($channel === 'sms' || $channel === 'whatsapp') {
            return $channel;
        }

        return config('security.twilio.whatsapp_from') ? 'whatsapp' : 'sms';
    }

    /** 0912345678 -> +84912345678 (E.164 cho Twilio). */
    public static function toE164Vn(string $phone): string
    {
        return '+84'.substr(Address::normalizePhone($phone), 1);
    }

    private static function withPrefix(string $number, string $prefix): string
    {
        $number = str_replace(' ', '', trim($number));

        return str_starts_with($number, $prefix) ? $number : $prefix.$number;
    }

    private static function deliver(string $kind, string $phone, string $to, string $sender, string $text): void
    {
        try {
            self::twilioPost($kind, $to, $sender, $text);
        } catch (DeliveryError $e) {
            // Dev: vẫn ghi mã ra log để không bị kẹt khi tài khoản Twilio dùng thử bị từ chối. Production: báo lỗi.
            if (app()->environment('production')) {
                throw $e;
            }
            self::devPrint($kind.' (Twilio từ chối, xem log)', $phone, '', $text);
        }
    }

    private static function twilioPost(string $kind, string $to, string $sender, string $text): void
    {
        $sid = (string) config('security.twilio.account_sid');
        $url = "https://api.twilio.com/2010-04-01/Accounts/{$sid}/Messages.json";

        try {
            $response = Http::asForm()
                ->withBasicAuth($sid, (string) config('security.twilio.auth_token'))
                ->timeout(15)
                ->post($url, ['To' => $to, 'From' => $sender, 'Body' => $text]);
        } catch (ConnectionException $e) {
            Log::channel('security')->error("Không kết nối được Twilio ({$kind}): ".$e::class);
            throw new DeliveryError("Không gửi được {$kind}", 0, $e);
        }

        if ($response->failed()) {
            $code = $response->json('code');
            $message = preg_replace('/\+?\d{6,}/', '***', (string) $response->json('message')) ?? '';
            Log::channel('security')->error(sprintf(
                'Twilio từ chối %s: HTTP %d, mã %s (%s) %s',
                $kind,
                $response->status(),
                (string) $code,
                self::TWILIO_HINTS[$code] ?? 'xem twilio.com/docs/api/errors',
                mb_substr($message, 0, 200),
            ));
            throw new DeliveryError("Không gửi được {$kind}");
        }

        Log::channel('security')->info("Twilio đã nhận {$kind}, sid=".(string) $response->json('sid'));
    }

    /** Dev: in nội dung ra log. Production: không được gửi -> báo lỗi (không ghi mã ra log). */
    private static function devPrint(string $kind, string $to, string $subject, string $text): void
    {
        if (app()->environment('production')) {
            throw new DeliveryError("Chưa cấu hình dịch vụ gửi {$kind}");
        }
        if (app()->environment('testing')) {
            self::$outbox[] = ['kind' => $kind, 'to' => $to, 'subject' => $subject, 'text' => $text];
        }
        Log::info("[DEV {$kind}] to={$to} subject={$subject}\n{$text}");
    }
}
