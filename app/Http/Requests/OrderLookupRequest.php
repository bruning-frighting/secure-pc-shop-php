<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Support\Address;
use Illuminate\Foundation\Http\FormRequest;

class OrderLookupRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'order_code' => ['required', 'string', 'regex:/^PC[A-Z0-9]{10}$/'],
            'phone' => ['required', 'string', 'max:30', function (string $attr, mixed $value, \Closure $fail): void {
                if (! Address::isValidMobile((string) $value)) {
                    $fail('Số điện thoại không hợp lệ. Vui lòng nhập số di động Việt Nam gồm 10 chữ số, ví dụ 0912345678.');
                }
            }],
        ];
    }

    public function messages(): array
    {
        return [
            'order_code.required' => 'Vui lòng nhập thông tin này.',
            'order_code.regex' => 'Mã đơn hàng gồm 12 ký tự, bắt đầu bằng PC.',
            'phone.required' => 'Vui lòng nhập thông tin này.',
        ];
    }
}
