{{-- Chi tiết đơn hàng - dùng chung cho khách đã đăng nhập và khách vãng lai --}}
<div class="order-head">
  <div><h1>Đơn hàng {{ $order->order_code }}</h1><span class="muted">Đặt lúc {{ $order->created_at->format('H:i d/m/Y') }}</span></div>
  <div class="order-badges"><x-shop.status-badges :order="$order" /></div>
</div>
@if ($order->status !== 'cancelled')
@php($cur = ['pending' => 0, 'awaiting_payment' => 0, 'paid' => 1, 'processing' => 2, 'shipping' => 3, 'completed' => 4][$order->status] ?? 0)
<ol class="timeline">
  @foreach (['Đặt hàng', 'Xác nhận / thanh toán', 'Chuẩn bị hàng', 'Đang giao', 'Hoàn thành'] as $i => $label)
    <li class="{{ $i <= $cur ? 'done' : '' }}"><span></span>{{ $label }}</li>
  @endforeach
</ol>
@endif
<div class="grid-2 order-grid">
  <div class="box">
    <h3><x-icon name="map-pin" /> Thông tin nhận hàng</h3>
    <p><b>{{ $order->recipient_name }}</b> · {{ $phone }}</p>
    <p>{{ $address }}</p>
    @if ($order->note)<p class="muted">Ghi chú: {{ $order->note }}</p>@endif
  </div>
  <div class="box">
    <h3><x-icon name="credit-card" /> Thanh toán</h3>
    <p>{{ $order->paymentMethodLabel() }}</p>
    <p><span class="badge badge-{{ ['paid' => 'ok', 'unpaid' => 'warn', 'failed' => 'danger', 'refunded' => 'muted'][$order->payment_status] ?? 'muted' }}">{{ $order->paymentStatusLabel() }}</span>@if ($order->paid_at) <span class="muted">lúc {{ $order->paid_at->format('H:i d/m/Y') }}</span>@endif</p>
  </div>
</div>
<table class="table cart-table">
  <thead><tr><th>Sản phẩm</th><th class="r">Đơn giá</th><th class="c">SL</th><th class="r">Thành tiền</th></tr></thead>
  <tbody>
  @foreach ($order->items as $it)
    <tr>
      <td class="prod">@if ($it->product && $it->product->cover())<img src="{{ asset('uploads/'.$it->product->cover()) }}" alt="">@endif<span>{{ $it->product_name }}</span></td>
      <td class="r">{{ money($it->unit_price) }}</td>
      <td class="c">{{ $it->quantity }}</td>
      <td class="r">{{ money($it->unit_price * $it->quantity) }}</td>
    </tr>
  @endforeach
  </tbody>
  <tfoot>
    <tr><td colspan="3">Tạm tính</td><td class="r">{{ money($order->subtotal) }}</td></tr>
    <tr><td colspan="3">Phí vận chuyển</td><td class="r">{{ $order->shipping_fee ? money($order->shipping_fee) : 'Miễn phí' }}</td></tr>
    <tr class="total"><td colspan="3">Tổng cộng</td><td class="r">{{ money($order->total) }}</td></tr>
  </tfoot>
</table>
<div class="actions">
  @if (in_array($order->payment_method, ['vnpay', 'momo'], true) && $order->payment_status !== 'paid' && $order->status !== 'cancelled')
    <a class="btn btn-primary" href="{{ route('checkout.pay', ['code' => $order->order_code]) }}"><x-icon name="credit-card" /> Thanh toán ngay</a>
  @endif
  @if (in_array($order->status, ['pending', 'awaiting_payment'], true) && $order->payment_status !== 'paid')
  <form method="post" action="{{ route('checkout.cancel', ['code' => $order->order_code]) }}">
    @csrf
    <button class="btn btn-danger-outline" type="submit" data-confirm="Bạn chắc chắn muốn hủy đơn hàng này?">Hủy đơn hàng</button>
  </form>
  @endif
</div>
