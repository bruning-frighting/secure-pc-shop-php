<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class LoginRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'identifier' => ['required', 'string', 'max:255'],
            'password' => ['required', 'string', 'max:128'],
            'next' => ['nullable', 'string', 'max:2048'],
        ];
    }

    public function messages(): array
    {
        return [
            'identifier.required' => 'Vui lòng nhập thông tin này.',
            'identifier.max' => 'Thông tin đăng nhập quá dài.',
            'password.required' => 'Vui lòng nhập thông tin này.',
            'password.max' => 'Mật khẩu không được vượt quá 128 ký tự.',
        ];
    }
}
