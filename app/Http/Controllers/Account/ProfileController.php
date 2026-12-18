<?php

namespace App\Http\Controllers\Account;

use App\Exceptions\OtpError;
use App\Http\Controllers\Controller;
use App\Http\Requests\CodeRequest;
use App\Http\Requests\ProfileRequest;
use App\Models\User;
use App\Services\FieldCrypto;
use App\Services\Otp;
use App\Services\Passwords;
use App\Services\SecurityLog;
use App\Support\Address;
use Illuminate\Http\Request;

final class ProfileController extends Controller
{
    public function show(Request $request)
    {
        $user = $request->user();

        return view('account.profile', [
            'user' => $user,
            'address' => $this->addressOf($user),
            'phoneMasked' => $this->maskedPhone($user),
        ]);
    }

    public function update(ProfileRequest $request)
    {
        $user = $request->user();
        $phone = Address::normalizePhone((string) $request->input('phone'));
        $phoneChanged = $request->phoneChanged();

        if ($phoneChanged) {
            if (! Passwords::verify((string) $request->input('current_password'), $user->password_hash)) {
                SecurityLog::event('reauth_failed', null, $user->id);

                return back()->withInput($request->except(['current_password']))->with('danger', 'Mật khẩu xác nhận không đúng.');
            }

            $phoneHash = FieldCrypto::phoneHash($phone);
            $taken = User::query()->where('phone_hash', $phoneHash)->whereKeyNot($user->id)->exists();
            if ($taken) {
                return back()->withInput($request->except(['current_password']))->with('danger', 'Số điện thoại này đã được dùng cho tài khoản khác.');
            }
        }

        $attrs = [
            'full_name' => trim((string) $request->input('full_name')),
        ];
        if ($phoneChanged) {
            $attrs += [
                'phone_enc' => FieldCrypto::encrypt($phone),
                'phone_hash' => FieldCrypto::phoneHash($phone),
                'phone_verified' => false,
                'mfa_sms' => false,
            ];
        }

        $province = (string) $request->input('province', '');
        if ($province !== '') {
            $attrs['address_enc'] = FieldCrypto::encrypt(json_encode([
                'province' => $province,
                'ward' => (string) $request->input('ward', ''),
                'street' => trim((string) $request->input('street', '')),
            ], JSON_UNESCAPED_UNICODE));
        }

        $user->forceFill($attrs)->save();
        if ($phoneChanged) {
            // Mã đã gửi tới số cũ không còn giá trị cho số mới.
            $request->session()->forget(['verify_phone_otp', 'enable_mfa_otp']);
        }
        SecurityLog::event('profile_updated', null, $user->id);

        return redirect()->route('account.profile')->with('success', 'Đã lưu thông tin cá nhân.');
    }

    public function verifyPhoneForm(Request $request)
    {
        $user = $request->user();
        if (! $user->phone_enc || $user->phone_verified) {
            return redirect()->route('account.profile');
        }

        return view('account.verify_phone', ['phoneMasked' => $this->maskedPhone($user)]);
    }

    public function sendPhoneCode(Request $request)
    {
        $user = $request->user();
        if (! $user->phone_enc || $user->phone_verified) {
            return redirect()->route('account.profile');
        }

        try {
            $otpId = Otp::issue('verify_phone', 'sms', (string) FieldCrypto::decrypt($user->phone_enc), $user->id);
        } catch (OtpError $e) {
            return redirect()->route('account.verify_phone')->with('warning', $e->getMessage());
        }

        $request->session()->put('verify_phone_otp', $otpId);

        return redirect()->route('account.verify_phone')->with(
            'info',
            'Đã gửi mã xác thực qua ' . $this->phoneChannelLabel() . ' tới số ' . $this->maskedPhone($user) . '.'
        );
    }

    public function verifyPhone(CodeRequest $request)
    {
        $user = $request->user();
        if (! $user->phone_enc || $user->phone_verified) {
            return redirect()->route('account.profile');
        }

        $otpId = (int) $request->session()->get('verify_phone_otp', 0);
        $phone = (string) FieldCrypto::decrypt($user->phone_enc);
        if ($otpId > 0 && Otp::verify($otpId, (string) $request->input('code'), 'verify_phone', $user->id, null, $phone)) {
            $user->forceFill(['phone_verified' => true])->save();
            $request->session()->forget('verify_phone_otp');
            SecurityLog::event('phone_verified', null, $user->id);

            return redirect()->route('account.profile')->with('success', 'Đã xác minh số điện thoại.');
        }

        return back()->with('danger', 'Mã không đúng hoặc đã hết hạn.');
    }

    /** @return array{province:string,ward:string,street:string} */
    private function addressOf(User $user): array
    {
        $empty = ['province' => '', 'ward' => '', 'street' => ''];
        $raw = FieldCrypto::decrypt($user->address_enc);
        $data = $raw ? json_decode($raw, true) : null;

        return is_array($data) ? array_merge($empty, array_intersect_key($data, $empty)) : $empty;
    }

    private function maskedPhone(User $user): string
    {
        $phone = (string) FieldCrypto::decrypt($user->phone_enc);

        return $phone === '' ? '' : str_repeat('*', max(0, strlen($phone) - 3)) . substr($phone, -3);
    }

    private function phoneChannelLabel(): string
    {
        return config('security.phone_otp_channel') === 'whatsapp' ? 'WhatsApp' : 'tin nhắn SMS';
    }
}
