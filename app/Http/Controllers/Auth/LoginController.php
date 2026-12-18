<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Auth\Concerns\LoginFlow;
use App\Http\Controllers\Controller;
use App\Http\Requests\LoginRequest;
use App\Models\User;
use App\Services\FieldCrypto;
use App\Services\Passwords;
use App\Services\SecurityLog;
use App\Support\Address;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

final class LoginController extends Controller
{
    use LoginFlow;

    private const GENERIC_LOGIN_ERROR = 'Email/số điện thoại hoặc mật khẩu không đúng.';
    private const MAX_FAILED_LOGINS = 5;
    private const LOCKOUT_MINUTES = 15;

    public function show(Request $request)
    {
        if ($request->user()) {
            return redirect()->route('shop.home');
        }

        return view('auth.login');
    }

    public function login(LoginRequest $request)
    {
        if ($request->user()) {
            return redirect()->route('shop.home');
        }

        $identifier = trim((string) $request->input('identifier'));
        $password = (string) $request->input('password');
        $next = (string) $request->input('next', '');
        $user = $this->findUser($identifier);

        // F9: tài khoản không tồn tại, bị khóa và sai mật khẩu đều trả cùng một thông báo và đều tốn thời gian băm.
        if (! $user) {
            Passwords::dummyVerify();
            SecurityLog::event('login_failed', 'unknown ' . SecurityLog::mask($identifier));

            return $this->failed();
        }

        if ($user->locked_until && $user->locked_until->isFuture()) {
            Passwords::dummyVerify();
            SecurityLog::event('login_locked', null, $user->id);

            return $this->failed();
        }

        // Luôn kiểm mật khẩu trước (tốn một lần Argon2id) rồi mới xét is_active: tài khoản bị vô hiệu hóa
        // không được trả lời nhanh hơn các nhánh khác (F9).
        $passwordOk = Passwords::verify($password, $user->password_hash);
        if (! $user->is_active || ! $passwordOk) {
            $failed = (int) $user->failed_logins + 1;
            $attrs = ['failed_logins' => $failed];
            if ($failed >= self::MAX_FAILED_LOGINS) {
                $attrs['locked_until'] = now()->addMinutes(self::LOCKOUT_MINUTES);
                $attrs['failed_logins'] = 0;
                SecurityLog::event('account_locked', null, $user->id);
            }
            $user->forceFill($attrs)->save();
            SecurityLog::event('login_failed', SecurityLog::mask($identifier), $user->id);

            return $this->failed();
        }

        $user->forceFill(['failed_logins' => 0, 'locked_until' => null]);
        if (Passwords::needsRehash($user->password_hash)) {
            $user->password_hash = Passwords::hash($password);
        }
        $user->save();

        if (! $user->email_verified) {
            $this->startEmailVerification($request, $user, $next);
            $request->session()->flash('info', 'Vui lòng xác minh email trước khi đăng nhập. Chúng tôi vừa gửi mã tới email của bạn.');

            return redirect()->route('auth.verify_email');
        }

        return $this->afterPasswordOk($request, $user, $next);
    }

    public function logout(Request $request)
    {
        if (Auth::check()) {
            SecurityLog::event('logout', null, $request->user()->id);
        }

        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('shop.home')->with('info', 'Bạn đã đăng xuất.');
    }

    private function failed()
    {
        return back()->withInput(['identifier' => request('identifier')])->with('danger', self::GENERIC_LOGIN_ERROR);
    }

    /** Email nếu có "@", ngược lại tìm theo hash số điện thoại di động hợp lệ. */
    private function findUser(string $identifier): ?User
    {
        if ($identifier === '') {
            return null;
        }
        if (str_contains($identifier, '@')) {
            return User::query()->where('email', mb_strtolower($identifier))->first();
        }
        if (! Address::isValidMobile($identifier)) {
            return null;
        }

        // Chỉ đăng nhập bằng SĐT ĐÃ XÁC MINH: không ai dùng được số của người khác mà mình chưa chứng minh sở hữu.
        return User::query()
            ->where('phone_hash', FieldCrypto::phoneHash(Address::normalizePhone($identifier)))
            ->where('phone_verified', true)
            ->first();
    }
}
