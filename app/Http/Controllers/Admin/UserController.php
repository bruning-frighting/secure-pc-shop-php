<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Exceptions\DecryptionFailed;
use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\User;
use App\Services\FieldCrypto;
use App\Services\SecurityLog;
use App\Support\Like;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

final class UserController extends Controller
{
    public function index(Request $request): View
    {
        $term = mb_strtolower(mb_substr(trim((string) $request->query('q', '')), 0, 100));

        $query = User::query();
        if ($term !== '') {
            $query->whereRaw("email LIKE ? ESCAPE '\\'", ['%'.Like::escape($term).'%']);
        }

        $users = $query->orderByDesc('id')->limit(500)->get();
        $orderCounts = Order::query()
            ->whereNotNull('user_id')
            ->groupBy('user_id')
            ->selectRaw('user_id, COUNT(*) AS n')
            ->pluck('n', 'user_id');

        $phones = [];
        foreach ($users as $user) {
            $phones[$user->id] = $this->maskedPhone($user);
        }

        return view('admin.users', [
            'users' => $users,
            'term' => $term,
            'orderCounts' => $orderCounts,
            'phones' => $phones,
        ]);
    }

    public function toggle(Request $request, int $uid): RedirectResponse
    {
        $admin = $request->user();
        $target = User::query()->findOrFail($uid);

        if ($target->id === $admin->id) {
            return back()->with('danger', 'Không thể tự khóa tài khoản của chính mình.');
        }
        if ($target->role === 'admin') {
            return back()->with('danger', 'Không thể khóa tài khoản quản trị viên.');
        }

        $target->is_active = ! $target->is_active;
        // Đăng xuất mọi phiên của tài khoản này và xóa khóa đăng nhập tạm.
        $target->session_version = (int) $target->session_version + 1;
        $target->locked_until = null;
        $target->failed_logins = 0;
        $target->save();

        SecurityLog::event(
            'user_toggled',
            'user='.$target->id.' email='.SecurityLog::mask((string) $target->email).' active='.($target->is_active ? 'True' : 'False'),
            $admin->id,
        );

        return redirect()->route('admin.users')
            ->with('success', $target->is_active ? 'Đã mở khóa tài khoản.' : 'Đã khóa tài khoản.');
    }

    /** Số điện thoại đã che (dạng 091****678). Giải mã lỗi -> '—' và ghi nhật ký, không hiển thị giá trị lỗi. */
    private function maskedPhone(User $user): string
    {
        if ($user->phone_enc === null) {
            return '';
        }

        try {
            $phone = (string) FieldCrypto::decrypt($user->phone_enc);
        } catch (DecryptionFailed) {
            SecurityLog::event('field_tamper', 'user='.$user->id.' phone', $user->id);

            return '—';
        }

        return strlen($phone) >= 7 ? substr($phone, 0, 3).'****'.substr($phone, -3) : '****';
    }
}
