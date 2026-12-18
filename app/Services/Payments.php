<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\ConfigurationError;
use App\Models\Order;
use DateTimeZone;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * VNPay (HMAC-SHA512) và MoMo (HMAC-SHA256), sandbox hoặc cổng giả lập (mockpay).
 * Mirror app/payments.py. Cổng giả lập chỉ bật khi APP_ENV != production (F1).
 */
final class Payments
{
    public const MOMO_RESULT_FIELDS = [
        'accessKey', 'amount', 'extraData', 'message', 'orderId', 'orderInfo', 'orderType',
        'partnerCode', 'payType', 'requestId', 'responseTime', 'resultCode', 'transId',
    ];

    public static function vnTz(): DateTimeZone
    {
        return new DateTimeZone('Asia/Ho_Chi_Minh');
    }

    public static function newTxnRef(string $orderCode): string
    {
        return $orderCode.'-'.strtoupper(bin2hex(random_bytes(3)));
    }

    /** Cổng giả lập đang hoạt động (chung cho cả hai nhà cung cấp). */
    public static function isMock(): bool
    {
        return self::vnpayIsMock() || self::momoIsMock();
    }

    /** Ở production không bao giờ là mock (F1). */
    private static function mockAllowed(): bool
    {
        return (bool) config('payments.mock.enabled') && ! app()->environment('production');
    }

    // ===================================================================
    // VNPay
    // ===================================================================
    public static function vnpayIsMock(): bool
    {
        if (! self::mockAllowed()) {
            return false;
        }

        return config('payments.vnpay.tmn_code') === '' || config('payments.vnpay.tmn_code') === null
            || config('payments.vnpay.hash_secret') === '' || config('payments.vnpay.hash_secret') === null;
    }

    private static function vnpaySecret(): string
    {
        if (self::vnpayIsMock()) {
            return self::mockSecret();
        }
        $secret = (string) config('payments.vnpay.hash_secret');
        if ($secret === '') {
            throw new ConfigurationError('VNPAY_HASH_SECRET chưa được cấu hình.');
        }

        return $secret;
    }

    /** Chuỗi cần ký: khóa a-z, giá trị mã hóa kiểu quote_plus, bỏ vnp_SecureHash(Type) và giá trị rỗng. */
    public static function vnpayHashData(array $params): string
    {
        $items = [];
        foreach ($params as $k => $v) {
            $k = (string) $k;
            if (! str_starts_with($k, 'vnp_') || in_array($k, ['vnp_SecureHash', 'vnp_SecureHashType'], true)) {
                continue;
            }
            if ($v === null || $v === '' || is_array($v)) {
                continue;
            }
            $items[$k] = (string) $v;
        }
        ksort($items, SORT_STRING);

        $parts = [];
        foreach ($items as $k => $v) {
            $parts[] = $k.'='.str_replace('%20', '+', rawurlencode($v));
        }

        return implode('&', $parts);
    }

    public static function vnpaySign(array $params): string
    {
        return hash_hmac('sha512', self::vnpayHashData($params), self::vnpaySecret());
    }

    public static function vnpayVerify(array $params): bool
    {
        $received = strtolower((string) ($params['vnp_SecureHash'] ?? ''));
        if ($received === '') {
            return false;
        }

        return hash_equals(self::vnpaySign($params), $received);
    }

    public static function vnpayPaymentUrl(Order $order, string $txnRef, string $clientIp): string
    {
        $now = now()->setTimezone(self::vnTz());
        $params = [
            'vnp_Version' => '2.1.0',
            'vnp_Command' => 'pay',
            'vnp_TmnCode' => (string) (config('payments.vnpay.tmn_code') ?: 'MOCKTMN'),
            'vnp_Amount' => (string) ($order->total * 100),
            'vnp_CurrCode' => 'VND',
            'vnp_TxnRef' => $txnRef,
            'vnp_OrderInfo' => 'Thanh toan don hang '.$order->order_code,
            'vnp_OrderType' => 'other',
            'vnp_Locale' => 'vn',
            'vnp_ReturnUrl' => self::publicUrl('checkout.vnpay_return'),
            'vnp_IpAddr' => $clientIp,
            'vnp_CreateDate' => $now->format('YmdHis'),
            'vnp_ExpireDate' => $now->copy()->addMinutes(max(1, (int) config('payments.gateway_link_minutes')))->format('YmdHis'),
        ];
        $query = self::vnpayHashData($params).'&vnp_SecureHash='.self::vnpaySign($params);
        $base = self::vnpayIsMock() ? route('mockpay.vnpay', [], false) : (string) config('payments.vnpay.url');

        return $base.'?'.$query;
    }

    // ===================================================================
    // MoMo
    // ===================================================================
    public static function momoIsMock(): bool
    {
        if (! self::mockAllowed()) {
            return false;
        }

        return empty(config('payments.momo.partner_code')) || empty(config('payments.momo.access_key'))
            || empty(config('payments.momo.secret_key'));
    }

    /** @return array{0:string,1:string,2:string} [partnerCode, accessKey, secretKey] */
    public static function momoKeys(): array
    {
        if (self::momoIsMock()) {
            return ['MOCKPARTNER', 'MOCKACCESS', self::mockSecret()];
        }
        $keys = [
            (string) config('payments.momo.partner_code'),
            (string) config('payments.momo.access_key'),
            (string) config('payments.momo.secret_key'),
        ];
        if (in_array('', $keys, true)) {
            throw new ConfigurationError('Thiếu cấu hình MOMO_PARTNER_CODE / MOMO_ACCESS_KEY / MOMO_SECRET_KEY.');
        }

        return $keys;
    }

    public static function momoResultSignature(array $data): string
    {
        [, $accessKey, $secret] = self::momoKeys();
        $fields = $data;
        $fields['accessKey'] = $accessKey;
        $parts = [];
        foreach (self::MOMO_RESULT_FIELDS as $k) {
            $parts[] = $k.'='.(string) ($fields[$k] ?? '');

        }

        return hash_hmac('sha256', implode('&', $parts), $secret);
    }

    public static function momoVerify(array $data): bool
    {
        $received = (string) ($data['signature'] ?? '');
        if ($received === '') {
            return false;
        }

        return hash_equals(self::momoResultSignature($data), $received);
    }

    public static function momoCreateSignature(array $body): string
    {
        [, $accessKey, $secret] = self::momoKeys();
        $raw = 'accessKey='.$accessKey
            .'&amount='.($body['amount'] ?? '')
            .'&extraData='.($body['extraData'] ?? '')
            .'&ipnUrl='.($body['ipnUrl'] ?? '')
            .'&orderId='.($body['orderId'] ?? '')
            .'&orderInfo='.($body['orderInfo'] ?? '')
            .'&partnerCode='.($body['partnerCode'] ?? '')
            .'&redirectUrl='.($body['redirectUrl'] ?? '')
            .'&requestId='.($body['requestId'] ?? '')
            .'&requestType='.($body['requestType'] ?? '');

        return hash_hmac('sha256', $raw, $secret);
    }

    /** Trả về URL trang thanh toán MoMo (hoặc cổng giả lập). Endpoint chỉ lấy từ cấu hình (A01). */
    public static function momoCreatePayment(Order $order, string $txnRef): string
    {
        [$partner] = self::momoKeys();
        $body = [
            'partnerCode' => $partner,
            'requestId' => (string) Str::uuid(),
            'amount' => (string) $order->total,
            'orderId' => $txnRef,
            'orderInfo' => 'Thanh toan don hang '.$order->order_code,
            'redirectUrl' => self::publicUrl('checkout.momo_return'),
            'ipnUrl' => self::publicUrl('checkout.momo_ipn'),
            'requestType' => 'captureWallet',
            'extraData' => '',
            'lang' => 'vi',
        ];
        $body['signature'] = self::momoCreateSignature($body);

        if (self::momoIsMock()) {
            return route('mockpay.momo', [], false).'?'.http_build_query($body);
        }

        $endpoint = (string) config('payments.momo.endpoint');
        $data = Http::acceptJson()->timeout(15)->post($endpoint, $body)->json();
        if (! is_array($data) || (string) ($data['resultCode'] ?? '') !== '0' || empty($data['payUrl'])) {
            throw new RuntimeException('Không tạo được giao dịch MoMo');
        }

        return (string) $data['payUrl'];
    }

    // ===================================================================
    // Helpers
    // ===================================================================
    public static function mockSecret(): string
    {
        $secret = (string) config('payments.mock.secret');
        if ($secret === '') {
            throw new ConfigurationError('MOCK_GATEWAY_SECRET chưa được cấu hình.');
        }

        return $secret;
    }

    private static function publicUrl(string $routeName): string
    {
        return rtrim((string) config('payments.public_base_url'), '/').route($routeName, [], false);
    }
}
