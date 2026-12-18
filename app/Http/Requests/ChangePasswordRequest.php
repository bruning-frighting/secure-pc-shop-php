<?php

namespace App\Http\Requests;

use App\Services\PasswordPolicy;
use Illuminate\Foundation\Http\FormRequest;

final class ChangePasswordRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'current_password' => ['required', 'string', 'max:128'],
            'password' => ['required', 'string', 'max:128', function (string $attribute, mixed $value, \Closure $fail) {
                $email = (string) ($this->user()?->email ?? '');
                $problems = PasswordPolicy::problems((string) $value, $email);
                if ($problems !== []) {
                    $fail(implode(' ', $problems));
                }
            }],
            'confirm' => ['required', 'string', 'same:password'],
        ];
    }

    public function messages(): array
    {
        return [
            'current_password.required' => 'Vui lòng nhập thông tin này.',
            'current_password.max' => 'Mật khẩu không được vượt quá 128 ký tự.',
            'password.required' => 'Vui lòng nhập thông tin này.',
            'password.max' => 'Mật khẩu không được vượt quá 128 ký tự.',
            'confirm.required' => 'Vui lòng nhập thông tin này.',
            'confirm.same' => 'Mật khẩu xác nhận không khớp.',
        ];
    }
}
