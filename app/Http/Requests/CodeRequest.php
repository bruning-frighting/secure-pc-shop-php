<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class CodeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'code' => ['required', 'string', 'digits:6'],
        ];
    }

    public function messages(): array
    {
        return [
            'code.required' => 'Vui lòng nhập mã xác thực.',
            'code.digits' => 'Mã xác thực gồm 6 chữ số.',
        ];
    }
}
