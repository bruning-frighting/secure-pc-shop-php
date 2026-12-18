<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class PasskeyNameRequest extends FormRequest
{
    /** Tên khóa: không chứa ký tự HTML/SQL/shell (như forms.PasskeyNameForm). */
    public const NAME_RE = '/\A[^<>"\'`;{}\\\\]*\z/u';

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name' => ['nullable', 'string', 'max:60', 'regex:' . self::NAME_RE],
        ];
    }

    public function messages(): array
    {
        return [
            'name.max' => 'Tên khóa không được vượt quá 60 ký tự.',
            'name.regex' => 'Tên khóa chứa ký tự không hợp lệ.',
        ];
    }
}
