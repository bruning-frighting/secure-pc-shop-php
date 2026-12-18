<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Exceptions\DecryptionFailed;
use App\Http\Controllers\Controller;
use App\Http\Requests\OrderStatusRequest;
use App\Models\Order;
use App\Models\PaymentTransaction;
use App\Services\FieldCrypto;
use App\Services\OrderService;
use App\Services\SecurityLog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

final class OrderController extends Controller
{
    /** F15: bảng chuyển trạng thái đơn. Hủy đơn đi qua OrderService::cancel (chỉ khi service cho phép). */
    private const STATUS_NEXT = [
        'pending' => ['awaiting_payment', 'paid', 'processing', 'cancelled'],
        'awaiting_payment' => ['pending', 'paid', 'cancelled'],
        'paid' => ['processing', 'shipping', 'completed'],
        'processing' => ['shipping', 'completed'],
        'shipping' => ['completed'],
        'completed' => [],
        'cancelled' => [],
    ];

    /** F15: bảng chuyển trạng thái thanh toán. refunded chỉ từ paid; paid cần giao dịch khớp. */
    private const PAYMENT_NEXT = [
        'unpaid' => ['paid'],
        'failed' => ['unpaid', 'paid'],
        'paid' => ['refunded'],
        'refunded' => [],
    ];

    public function index(Request $request): View
    {
        $status = (string) $request->query('trang_thai', '');
        $code = strtoupper(substr(preg_replace('/[^A-Za-z0-9]/', '', (string) $request->query('ma', '')) ?? '', 0, 20));

        $query = Order::query()->with('items');
        if (array_key_exists($status, OrderStatusRequest::STATUS_CHOICES)) {
            $query->where('status', $status);
        }
        if ($code !== '') {
            $query->where('order_code', 'like', $code.'%');
        }

        return view('admin.orders', [
            'orders' => $query->orderByDesc('created_at')->limit(300)->get(),
            'status' => $status,
            'code' => $code,
            'statusChoices' => OrderStatusRequest::STATUS_CHOICES,
        ]);
    }

    public function show(string $code): View
    {
        $order = $this->findOrder($code);

        try {
            $phone = FieldCrypto::decrypt($order->phone_enc) ?? '';
            $address = FieldCrypto::decrypt($order->address_enc) ?? '';
            $email = $order->email_enc !== null
                ? (FieldCrypto::decrypt($order->email_enc) ?? '')
                : ($order->user?->email ?? '');
        } catch (DecryptionFailed) {
            // N4: dữ liệu mã hóa bị sửa/không giải mã được -> không hiển thị/so sánh giá trị lỗi.
            SecurityLog::event('field_tamper', 'order='.$order->order_code, $order->user_id);
            abort(500);
        }

        return view('admin.order_detail', [
            'order' => $order->load('items', 'user', 'transactions'),
            'phone' => $phone,
            'address' => $address,
            'email' => $email,
            'statusChoices' => OrderStatusRequest::STATUS_CHOICES,
            'paymentChoices' => OrderStatusRequest::PAYMENT_CHOICES,
        ]);
    }

    public function update(OrderStatusRequest $request, string $code): RedirectResponse
    {
        $order = $this->findOrder($code);
        $data = $request->validated();

        $error = $this->applyChange($order, $data['status'], $data['payment_status'], (int) $request->user()->id);
        if ($error !== null) {
            return back()->with('danger', $error);
        }

        return redirect()->route('admin.order_detail', $order->order_code)->with('success', 'Đã cập nhật đơn hàng.');
    }

    public function confirmBank(Request $request, string $code): RedirectResponse
    {
        $order = $this->findOrder($code);

        if ($order->payment_method !== 'bank' || $order->payment_status === 'paid' || $order->status === 'cancelled') {
            return back()->with('danger', 'Không thể xác nhận chuyển khoản cho đơn này.');
        }

        $error = $this->applyChange($order, 'paid', 'paid', (int) $request->user()->id);
        if ($error !== null) {
            return back()->with('danger', $error);
        }

        SecurityLog::event('bank_transfer_confirmed', 'order='.$order->order_code, $request->user()->id);

        return redirect()->route('admin.order_detail', $order->order_code)->with('success', 'Đã xác nhận đã nhận chuyển khoản.');
    }

    /** Trả về thông báo lỗi (tiếng Việt) hoặc null khi đã áp dụng. Khóa dòng đơn trong transaction. */
    private function applyChange(Order $order, string $newStatus, string $newPayment, int $adminId): ?string
    {
        $actor = 'admin:'.$adminId;

        return DB::transaction(function () use ($order, $newStatus, $newPayment, $adminId, $actor): ?string {
            $locked = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();
            $oldStatus = (string) $locked->status;
            $oldPayment = (string) $locked->payment_status;

            if ($oldStatus === 'cancelled') {
                return ($newStatus === 'cancelled' && $newPayment === $oldPayment)
                    ? null
                    : 'Đơn đã hủy không thể thay đổi.';
            }

            if ($newStatus === 'cancelled') {
                if ($newPayment !== $oldPayment) {
                    return 'Không đổi trạng thái thanh toán khi hủy đơn.';
                }
                if (! in_array('cancelled', self::STATUS_NEXT[$oldStatus] ?? [], true)) {
                    return 'Không thể hủy đơn ở trạng thái "'.$this->statusLabel($oldStatus).'".';
                }
                OrderService::cancel($locked, $actor);
                $locked->refresh();

                return $locked->status === 'cancelled' ? null : 'Không thể hủy đơn này.';
            }

            if ($newStatus !== $oldStatus && ! in_array($newStatus, self::STATUS_NEXT[$oldStatus] ?? [], true)) {
                return 'Không thể chuyển trạng thái từ "'.$this->statusLabel($oldStatus).'" sang "'.$this->statusLabel($newStatus).'".';
            }

            if ($newPayment !== $oldPayment && ! in_array($newPayment, self::PAYMENT_NEXT[$oldPayment] ?? [], true)) {
                return 'Không thể đổi thanh toán từ "'.$oldPayment.'" sang "'.$newPayment.'".';
            }

            $needsTransaction = ($newPayment === 'paid' && $oldPayment !== 'paid')
                || ($newPayment === 'refunded' && $oldPayment !== 'refunded')
                || ($newStatus === 'paid' && $oldStatus !== 'paid');
            if ($needsTransaction && ! PaymentTransaction::query()
                ->where('order_id', $locked->id)
                ->where('provider', $locked->payment_method)
                ->exists()) {
                return 'Chưa có giao dịch thanh toán khớp với đơn hàng.';
            }

            if ($newStatus === $oldStatus && $newPayment === $oldPayment) {
                return null;
            }

            $locked->status = $newStatus;
            $locked->payment_status = $newPayment;
            if ($newPayment === 'paid' && $locked->paid_at === null) {
                $locked->paid_at = now();
            }
            $locked->save();

            SecurityLog::event(
                'order_status_changed',
                'order='.$locked->order_code.' status='.$oldStatus.'->'.$newStatus.' pay='.$oldPayment.'->'.$newPayment,
                $adminId,
            );

            return null;
        });
    }

    private function findOrder(string $code): Order
    {
        return Order::query()
            ->where('order_code', $code)
            ->firstOrFail();
    }

    private function statusLabel(string $status): string
    {
        return OrderStatusRequest::STATUS_CHOICES[$status] ?? $status;
    }
}
