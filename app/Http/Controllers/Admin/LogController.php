<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\DbAuditLog;
use App\Models\SecurityEvent;
use Illuminate\Http\Request;
use Illuminate\View\View;

final class LogController extends Controller
{
    /** Nhãn tiếng Việt cho từng loại sự kiện (port EVENT_LABELS bản Flask). */
    public const LABELS = [
        'login_success' => 'Đăng nhập thành công', 'login_failed' => 'Đăng nhập sai mật khẩu',
        'account_locked' => 'Tạm khóa tài khoản', 'login_locked' => 'Đăng nhập khi đang bị khóa',
        '2fa_success' => 'Xác thực 2 lớp thành công', '2fa_failed' => 'Sai mã xác thực 2 lớp',
        '2fa_enabled' => 'Bật xác thực 2 lớp', '2fa_disabled' => 'Tắt xác thực 2 lớp',
        'passkey_added' => 'Thêm khóa bảo mật', 'passkey_removed' => 'Gỡ khóa bảo mật',
        'passkey_auth_failed' => 'Khóa bảo mật không hợp lệ', 'passkey_register_failed' => 'Lỗi đăng ký khóa bảo mật',
        'register' => 'Đăng ký tài khoản', 'register_duplicate' => 'Đăng ký trùng thông tin',
        'bot_register_blocked' => 'Chặn bot đăng ký', 'email_verified' => 'Xác minh email',
        'email_verify_failed' => 'Sai mã xác minh email', 'phone_verified' => 'Xác minh số điện thoại',
        'profile_updated' => 'Cập nhật hồ sơ', 'password_changed' => 'Đổi mật khẩu',
        'password_change_failed' => 'Đổi mật khẩu thất bại', 'password_reset_requested' => 'Yêu cầu đặt lại mật khẩu',
        'password_reset_unknown' => 'Đặt lại mật khẩu (tài khoản không tồn tại)',
        'password_reset_bad_code' => 'Sai mã đặt lại mật khẩu', 'password_reset_done' => 'Đặt lại mật khẩu thành công',
        'reauth_failed' => 'Xác nhận lại mật khẩu sai', 'logout' => 'Đăng xuất', 'logout_all' => 'Đăng xuất mọi thiết bị',
        'csrf_failed' => 'Chặn yêu cầu giả mạo (CSRF)', 'access_denied' => 'Truy cập trái phép',
        'order_created' => 'Tạo đơn hàng', 'order_cancelled' => 'Hủy đơn hàng',
        'order_lookup_failed' => 'Tra cứu đơn hàng sai thông tin', 'order_status_changed' => 'Đổi trạng thái đơn',
        'bank_transfer_confirmed' => 'Xác nhận chuyển khoản', 'payment_success' => 'Thanh toán thành công',
        'payment_failed' => 'Thanh toán thất bại', 'payment_bad_signature' => 'Sai chữ ký thanh toán',
        'payment_amount_mismatch' => 'Sai số tiền thanh toán', 'product_saved' => 'Lưu sản phẩm',
        'product_toggled' => 'Ẩn/hiện sản phẩm', 'product_image_xoa' => 'Gỡ ảnh sản phẩm',
        'product_image_dai-dien' => 'Đổi ảnh đại diện', 'category_created' => 'Thêm danh mục',
        'category_updated' => 'Sửa danh mục', 'user_toggled' => 'Khóa/mở khóa khách hàng', 'review_created' => 'Đánh giá sản phẩm',
        'field_tamper' => 'Dữ liệu mã hóa bị sửa', 'payment_duplicate' => 'Thanh toán trùng (cần hoàn tiền)',
        'payment_after_cancel' => 'Thanh toán sau khi đơn đã hủy', 'password_reset_locked' => 'Khóa đặt lại mật khẩu (đoán mã)',
        'password_reset_throttled' => 'Yêu cầu đặt lại mật khẩu quá nhanh',
    ];

    /** Sự kiện cần chú ý (được tô đậm trên trang nhật ký). */
    public const ALERTS = [
        'login_failed', 'account_locked', 'login_locked', '2fa_failed', 'passkey_auth_failed', 'csrf_failed',
        'access_denied', 'bot_register_blocked', 'payment_bad_signature', 'payment_amount_mismatch',
        'password_reset_bad_code', 'reauth_failed', 'order_lookup_failed', 'email_verify_failed',
        'field_tamper', 'payment_duplicate', 'payment_after_cancel', 'password_reset_locked',
    ];

    public function index(Request $request): View
    {
        $event = mb_substr((string) $request->query('su_kien', ''), 0, 50);

        $query = SecurityEvent::query();
        if ($event !== '') {
            $query->where('event', $event);
        }

        return view('admin.logs', [
            'events' => $query->orderByDesc('created_at')->limit(300)->get(),
            'audits' => DbAuditLog::query()->orderByDesc('changed_at')->limit(200)->get(),
            'kinds' => SecurityEvent::query()->distinct()->orderBy('event')->pluck('event'),
            'event' => $event,
            'labels' => self::LABELS,
            'alerts' => self::ALERTS,
        ]);
    }
}
