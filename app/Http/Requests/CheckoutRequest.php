<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Support\Address;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class CheckoutRequest extends FormRequest
{
    /** Họ tên: không chữ số, không ký tự nguy hiểm, không ký tự điều khiển/xuống dòng (chống header injection). */
    public const NAME_RE = '/^[^<>"\'`;{}\\\\0-9\x00-\x1F\x7F]{2,120}$/u';

    public function authorize(): bool
    {
        return true;
    }

    /** Chuyển khoản chỉ bật khi đã cấu hình tài khoản thật của cửa hàng (không có tài khoản mặc định). */
    public static function bankEnabled(): bool
    {
        return trim((string) config('payments.bank.bin')) !== ''
            && trim((string) config('payments.bank.account_no')) !== '';
    }

    /** @return list<string> phương thức thanh toán được phép (allowlist) */
    public static function allowedMethods(): array
    {
        return self::bankEnabled() ? ['cod', 'bank', 'vnpay', 'momo'] : ['cod', 'vnpay', 'momo'];
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'recipient_name' => ['required', 'string', 'min:2', 'max:120', fn (string $attr, mixed $value, \Closure $fail) => self::matches($value, self::NAME_RE, $fail, 'Họ tên chỉ gồm chữ cái và khoảng trắng.')],
            'phone' => ['required', 'string', 'max:30', function (string $attr, mixed $value, \Closure $fail): void {
                if (! Address::isValidMobile((string) $value)) {
                    $fail('Số điện thoại không hợp lệ. Vui lòng nhập số di động Việt Nam gồm 10 chữ số, ví dụ 0912345678.');
                }
            }],
            'email' => ['required', 'string', 'email:rfc', 'max:255'],
            'province' => ['required', 'string', 'max:10'],
            'ward' => ['required', 'string', 'max:10'],
            'street' => ['required', 'string', 'min:5', 'max:150', fn (string $attr, mixed $value, \Closure $fail) => self::matches($value, Address::STREET_RE, $fail, 'Địa chỉ chỉ gồm chữ, số và các dấu , . / -')],
            'note' => ['nullable', 'string', 'max:500'],
            'payment_method' => ['required', 'string', \Illuminate\Validation\Rule::in(self::allowedMethods())],
        ];
    }

    public function messages(): array
    {
        return [
            'recipient_name.required' => 'Vui lòng nhập thông tin này.',
            'recipient_name.min' => 'Họ và tên người nhận từ 2 đến 120 ký tự.',
            'recipient_name.max' => 'Họ và tên người nhận từ 2 đến 120 ký tự.',
            'recipient_name.regex' => 'Họ tên chỉ gồm chữ cái và khoảng trắng.',
            'phone.required' => 'Vui lòng nhập thông tin này.',
            'email.required' => 'Vui lòng nhập thông tin này.',
            'email.email' => 'Email không hợp lệ.',
            'email.max' => 'Email không hợp lệ.',
            'province.required' => 'Vui lòng chọn tỉnh / thành phố.',
            'ward.required' => 'Vui lòng chọn phường / xã.',
            'street.required' => 'Vui lòng nhập thông tin này.',
            'street.min' => 'Địa chỉ cụ thể từ 5 đến 150 ký tự.',
            'street.max' => 'Địa chỉ cụ thể từ 5 đến 150 ký tự.',
            'street.regex' => 'Địa chỉ chỉ gồm chữ, số và các dấu , . / -',
            'note.max' => 'Ghi chú tối đa 500 ký tự.',
            'payment_method.required' => 'Vui lòng chọn phương thức thanh toán.',
            'payment_method.in' => 'Vui lòng chọn phương thức thanh toán.',
        ];
    }

    private static function matches(mixed $value, string $pattern, \Closure $fail, string $message): void
    {
        if (! is_string($value) || preg_match($pattern, $value) !== 1) {
            $fail($message);
        }
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $v): void {
            if ($v->errors()->has('province') || $v->errors()->has('ward')) {
                return;
            }
            if (! Address::isValid((string) $this->input('province'), (string) $this->input('ward'))) {
                $v->errors()->add('ward', 'Phường / xã không thuộc tỉnh / thành phố đã chọn.');
            }
        });
    }

    /**
     * Dữ liệu đã chuẩn hóa (số điện thoại dạng 0xxxxxxxxx, ghi chú rỗng nếu không có).
     *
     * @return array{recipient_name:string,phone:string,email:string,province:string,ward:string,street:string,note:string,payment_method:string}
     */
    public function orderData(): array
    {
        $v = $this->validated();

        return [
            'recipient_name' => trim((string) $v['recipient_name']),
            'phone' => Address::normalizePhone((string) $v['phone']),
            'email' => (string) $v['email'],
            'province' => (string) $v['province'],
            'ward' => (string) $v['ward'],
            'street' => trim((string) $v['street']),
            'note' => trim((string) ($v['note'] ?? '')),
            'payment_method' => (string) $v['payment_method'],
        ];
    }
}
