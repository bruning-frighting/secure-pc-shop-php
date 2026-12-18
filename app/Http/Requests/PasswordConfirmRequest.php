<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class PasswordConfirmRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'password' => ['required', 'string', 'max:128'],
        ];
    }

    public function messages(): array
    {
        return [
            'password.required' => 'Vui lòng nhập mật khẩu.',
            'password.max' => 'Mật khẩu không được vượt quá 128 ký tự.',
        ];
    }
}
