<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** Allowlist cho đổi trạng thái đơn (tương đương OrderStatusForm bản Flask). Luật chuyển trạng thái nằm ở controller. */
final class OrderStatusRequest extends FormRequest
{
    public const STATUS_CHOICES = [
        'pending' => 'Chờ xác nhận',
        'awaiting_payment' => 'Chờ thanh toán',
        'paid' => 'Đã thanh toán',
        'processing' => 'Đang chuẩn bị',
        'shipping' => 'Đang giao',
        'completed' => 'Hoàn thành',
        'cancelled' => 'Đã hủy',
    ];

    public const PAYMENT_CHOICES = [
        'unpaid' => 'Chưa thanh toán',
        'paid' => 'Đã thanh toán',
        'refunded' => 'Đã hoàn tiền',
    ];

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'status' => ['required', 'string', 'in:'.implode(',', array_keys(self::STATUS_CHOICES))],
            'payment_status' => ['required', 'string', 'in:'.implode(',', array_keys(self::PAYMENT_CHOICES))],
        ];
    }
}
