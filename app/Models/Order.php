<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Factories\HasFactory;

/**
 * Đơn hàng. Tổng tiền (subtotal, shipping_fee, total) chỉ do OrderService/checkout tính lại ở máy chủ.
 * Không mass-assign trạng thái thanh toán từ request.
 */

class Order extends Model
{
    use HasFactory;

    public const ORDER_STATUS = [
        'pending' => 'Chờ xử lý',
        'awaiting_payment' => 'Chờ thanh toán',
        'paid' => 'Đã thanh toán',
        'processing' => 'Đang chuẩn bị',
        'shipping' => 'Đang giao',
        'completed' => 'Hoàn tất',
        'cancelled' => 'Đã hủy',
    ];

    public const PAYMENT_STATUS = [
        'unpaid' => 'Chưa thanh toán',
        'paid' => 'Đã thanh toán',
        'failed' => 'Thất bại',
        'refunded' => 'Đã hoàn tiền',
    ];

    public const PAYMENT_METHODS = [
        'cod' => 'Thanh toán khi nhận hàng (COD)',
        'bank' => 'Chuyển khoản ngân hàng (VietQR)',
        'vnpay' => 'VNPay',
        'momo' => 'MoMo',
    ];

    protected $table = 'orders';

    public $timestamps = false;

    protected $fillable = [
        'order_code',
        'user_id',
        'status',
        'payment_method',
        'payment_status',
        'subtotal',
        'shipping_fee',
        'total',
        'recipient_name',
        'phone_enc',
        'email_enc',
        'province_code',
        'ward_code',
        'address_enc',
        'note',
        'created_at',
        'paid_at',
    ];

    protected function casts(): array
    {
        return [
            'subtotal' => 'integer',
            'shipping_fee' => 'integer',
            'total' => 'integer',
            'created_at' => 'datetime',
            'paid_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class, 'order_id');
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(PaymentTransaction::class, 'order_id');
    }

    public function isGuest(): bool
    {
        return $this->user_id === null;
    }

    public function statusLabel(): string
    {
        return self::ORDER_STATUS[$this->status] ?? $this->status;
    }

    public function paymentStatusLabel(): string
    {
        return self::PAYMENT_STATUS[$this->payment_status] ?? $this->payment_status;
    }

    public function paymentMethodLabel(): string
    {
        return self::PAYMENT_METHODS[$this->payment_method] ?? $this->payment_method;
    }
}
