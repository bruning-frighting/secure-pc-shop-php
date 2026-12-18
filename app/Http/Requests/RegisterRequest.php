<?php

namespace App\Http\Requests;

use App\Services\PasswordPolicy;
use App\Services\SecurityLog;
use App\Support\Address;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\ValidationException;

final class RegisterRequest extends FormRequest
{
    /** Họ tên: không chứa ký tự HTML/SQL/shell và không có chữ số (như forms.NAME_RE). */
    public const NAME_RE = '/\A[^<>"\'`;{}\\\\0-9]{2,120}\z/u';

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'full_name' => ['required', 'string', 'min:2', 'max:120', 'regex:' . self::NAME_RE],
            'email' => ['required', 'string', 'email', 'max:255'],
            'phone' => ['required', 'string', 'max:20', function (string $attribute, mixed $value, \Closure $fail) {
                if (! Address::isValidMobile((string) $value)) {
                    $fail('Số điện thoại không hợp lệ. Vui lòng nhập số di động Việt Nam gồm 10 chữ số, ví dụ 0912345678.');
                }
            }],
            'password' => ['required', 'string', 'max:128', function (string $attribute, mixed $value, \Closure $fail) {
                $problems = PasswordPolicy::problems((string) $value, (string) $this->input('email'));
                if ($problems !== []) {
                    $fail(implode(' ', $problems));
                }
            }],
            'confirm' => ['required', 'string', 'same:password'],
            'agree' => ['accepted'],
            // Honeypot: người dùng thật để trống.
            'website' => ['nullable', 'string', 'max:0'],
        ];
    }

    public function messages(): array
    {
        return [
            'full_name.required' => 'Vui lòng nhập thông tin này.',
            'full_name.regex' => 'Họ tên chỉ gồm chữ cái và khoảng trắng.',
            'full_name.min' => 'Họ tên phải có từ 2 đến 120 ký tự.',
            'full_name.max' => 'Họ tên phải có từ 2 đến 120 ký tự.',
            'email.required' => 'Vui lòng nhập thông tin này.',
            'email.email' => 'Email không hợp lệ.',
            'email.max' => 'Email không được vượt quá 255 ký tự.',
            'phone.required' => 'Vui lòng nhập thông tin này.',
            'password.required' => 'Vui lòng nhập thông tin này.',
            'password.max' => 'Mật khẩu không được vượt quá 128 ký tự.',
            'confirm.required' => 'Vui lòng nhập thông tin này.',
            'confirm.same' => 'Mật khẩu nhập lại không khớp.',
            'agree.accepted' => 'Bạn cần đồng ý với điều khoản để tiếp tục.',
        ];
    }

    /**
     * Bot điền ô honeypot: ghi log rồi chuyển về trang đăng nhập, không tiết lộ lý do.
     */
    protected function failedValidation(Validator $validator): void
    {
        if (filled($this->input('website'))) {
            SecurityLog::event('bot_register_blocked', SecurityLog::mask((string) $this->input('email', '')), null);
            throw new ValidationException($validator, $this->redirectToLogin());
        }

        parent::failedValidation($validator);
    }

    private function redirectToLogin(): RedirectResponse
    {
        return redirect()->route('auth.login');
    }
}
