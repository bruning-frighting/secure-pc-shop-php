<?php

namespace App\Http\Requests;

use App\Services\FieldCrypto;
use App\Support\Address;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

final class ProfileRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'full_name' => ['required', 'string', 'min:2', 'max:120', 'regex:' . RegisterRequest::NAME_RE],
            'phone' => ['required', 'string', 'max:20', function (string $attribute, mixed $value, \Closure $fail) {
                if (! Address::isValidMobile((string) $value)) {
                    $fail('Số điện thoại không hợp lệ. Vui lòng nhập số di động Việt Nam gồm 10 chữ số, ví dụ 0912345678.');
                }
            }],
            // Bắt buộc chỉ khi đổi số điện thoại (F5).
            'current_password' => [$this->phoneChanged() ? 'required' : 'nullable', 'string', 'max:128'],
            'province' => ['nullable', 'string', 'max:10'],
            'ward' => ['nullable', 'string', 'max:10'],
            'street' => ['nullable', 'string', 'min:5', 'max:150', function (string $attribute, mixed $value, \Closure $fail) {
                if ((string) $value !== '' && ! preg_match(Address::STREET_RE, (string) $value)) {
                    $fail('Địa chỉ chỉ gồm chữ, số và các dấu , . / -');
                }
            }],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $v) {
            $province = (string) $this->input('province', '');
            $ward = (string) $this->input('ward', '');
            $street = (string) $this->input('street', '');

            if (($province !== '' || $ward !== '' || $street !== '') && ! Address::isValid($province, $ward)) {
                $v->errors()->add('ward', 'Vui lòng chọn đủ tỉnh / thành phố và phường / xã.');
            }
        });
    }

    public function messages(): array
    {
        return [
            'full_name.required' => 'Vui lòng nhập thông tin này.',
            'full_name.regex' => 'Họ tên chỉ gồm chữ cái và khoảng trắng.',
            'full_name.min' => 'Họ tên phải có từ 2 đến 120 ký tự.',
            'full_name.max' => 'Họ tên phải có từ 2 đến 120 ký tự.',
            'phone.required' => 'Vui lòng nhập thông tin này.',
            'current_password.required' => 'Cần nhập mật khẩu hiện tại để đổi số điện thoại.',
            'street.min' => 'Địa chỉ cụ thể từ 5 đến 150 ký tự.',
            'street.max' => 'Địa chỉ cụ thể từ 5 đến 150 ký tự.',
        ];
    }

    /** Số điện thoại mới khác số đang lưu (so sánh sau chuẩn hóa). */
    public function phoneChanged(): bool
    {
        $user = $this->user();
        if ($user === null) {
            return false;
        }
        $current = (string) (FieldCrypto::decrypt($user->phone_enc) ?? '');
        $new = Address::normalizePhone((string) $this->input('phone', ''));

        return $new !== '' && $new !== $current;
    }
}
