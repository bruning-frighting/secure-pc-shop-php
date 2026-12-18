<?php

namespace App\Http\Requests;

use App\Models\User;
use App\Services\PasswordPolicy;
use Illuminate\Foundation\Http\FormRequest;

final class ResetPasswordRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'code' => ['required', 'string', 'digits:6'],
            'password' => ['required', 'string', 'max:128', function (string $attribute, mixed $value, \Closure $fail) {
                $problems = PasswordPolicy::problems((string) $value, $this->accountEmail());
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
            'code.required' => 'Vui lòng nhập thông tin này.',
            'code.digits' => 'Mã xác thực gồm 6 chữ số.',
            'password.required' => 'Vui lòng nhập thông tin này.',
            'password.max' => 'Mật khẩu không được vượt quá 128 ký tự.',
            'confirm.required' => 'Vui lòng nhập thông tin này.',
            'confirm.same' => 'Mật khẩu nhập lại không khớp.',
        ];
    }

    /**
     * Email dùng cho luật "mật khẩu không chứa tên email". Ưu tiên email người dùng tự nhập ở bước Quên mật khẩu
     * (lưu cả khi tài khoản không tồn tại), để thông báo lỗi giống nhau dù tài khoản có hay không.
     * Đặt lại bằng SĐT: dùng email tài khoản (kẻ dò chỉ biết SĐT nên không tạo được khác biệt).
     */
    private function accountEmail(): string
    {
        $hint = (string) session('reset_email_hint', '');
        if ($hint !== '') {
            return $hint;
        }
        $uid = session('reset_uid');

        return $uid ? (string) (User::query()->find($uid)?->email ?? '') : '';
    }
}
