@extends('layouts.admin')
@section('title', 'Đơn '.$order->order_code)
@section('heading', 'Đơn hàng '.$order->order_code)
@section('content')
<p><a class="link" href="{{ route('admin.orders') }}"><x-icon name="arrow-left" /> Danh sách đơn hàng</a></p>
<div class="adm-form">
  <div class="adm-form-main">
    <section class="panel">
      <div class="panel-head"><h2>Sản phẩm</h2><div>@include('admin._partials.status_badge', ['order' => $order]) @include('admin._partials.pay_badge', ['order' => $order])</div></div>
      <div class="table-wrap"><table class="table cart-table">
        <thead><tr><th>Sản phẩm</th><th class="r">Đơn giá</th><th class="c">SL</th><th class="r">Thành tiền</th></tr></thead>
        <tbody>@foreach ($order->items as $it)<tr>
          <td class="prod">@if ($it->product && $it->product->cover())<img src="{{ asset('uploads/'.$it->product->cover()) }}" alt="">@endif<span>{{ $it->product_name }}</span></td>
          <td class="r">{{ money($it->unit_price) }}</td><td class="c">{{ $it->quantity }}</td><td class="r">{{ money($it->unit_price * $it->quantity) }}</td></tr>@endforeach</tbody>
        <tfoot>
          <tr><td colspan="3">Tạm tính</td><td class="r">{{ money($order->subtotal) }}</td></tr>
          <tr><td colspan="3">Phí vận chuyển</td><td class="r">{{ $order->shipping_fee ? money($order->shipping_fee) : 'Miễn phí' }}</td></tr>
          <tr class="total"><td colspan="3">Tổng cộng</td><td class="r">{{ money($order->total) }}</td></tr>
        </tfoot>
      </table></div>
    </section>
    <div class="grid-2">
      <section class="panel">
        <h2 class="panel-title"><x-icon name="map-pin" /> Giao hàng</h2>
        <p><b>{{ $order->recipient_name }}</b></p>
        <p><x-icon name="phone" /> {{ $phone }}</p>
        @if ($email)<p><x-icon name="mail" /> {{ $email }}</p>@endif
        <p>{{ $address }}</p>
        @if ($order->note)<p class="muted">Ghi chú: {{ $order->note }}</p>@endif
      </section>
      <section class="panel">
        <h2 class="panel-title"><x-icon name="credit-card" /> Thanh toán</h2>
        <dl class="kv">
          <dt>Phương thức</dt><dd>{{ $order->paymentMethodLabel() }}</dd>
          <dt>Trạng thái</dt><dd>@include('admin._partials.pay_badge', ['order' => $order])</dd>
          <dt>Đặt lúc</dt><dd>{{ $order->created_at->format('H:i d/m/Y') }}</dd>
          @if ($order->paid_at)<dt>Thanh toán lúc</dt><dd>{{ $order->paid_at->format('H:i d/m/Y') }}</dd>@endif
          <dt>Khách hàng</dt><dd>@if ($order->user_id)Thành viên #{{ $order->user_id }}@else Khách vãng lai @endif</dd>
        </dl>
        @if ($order->payment_method === 'bank' && $order->payment_status !== 'paid' && $order->status !== 'cancelled')
        <form method="post" action="{{ route('admin.order_confirm_bank', ['code' => $order->order_code]) }}" class="mt">
          @csrf
          <button class="btn btn-primary btn-block" type="submit" data-confirm="Xác nhận đã nhận đủ {{ money($order->total) }} với nội dung {{ $order->order_code }}?"><x-icon name="hand-coins" /> Xác nhận đã nhận tiền</button>
          <p class="help">Kiểm tra sao kê: số tiền {{ money($order->total) }}, nội dung chuyển khoản {{ $order->order_code }}.</p>
        </form>
        @endif
      </section>
    </div>
  </div>
  <aside class="adm-form-side">
    <form method="post" action="{{ route('admin.order_update', ['code' => $order->order_code]) }}" novalidate class="panel">
      @csrf
      <h2 class="panel-title">Cập nhật đơn hàng</h2>
      @include('admin._partials.select', ['name' => 'status', 'label' => 'Trạng thái đơn', 'options' => $statusChoices, 'selected' => $order->status])
      @include('admin._partials.select', ['name' => 'payment_status', 'label' => 'Thanh toán', 'options' => $paymentChoices, 'selected' => $order->payment_status])
      <p class="help">Hủy đơn sẽ hoàn lại tồn kho. Đơn đã hủy không thể mở lại.</p>
      <button class="btn btn-primary btn-block" type="submit"><x-icon name="check" /> Lưu thay đổi</button>
    </form>
  </aside>
</div>
@endsection
