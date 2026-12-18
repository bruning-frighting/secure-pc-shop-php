@extends('layouts.base')
@section('title', 'Đơn hàng '.$order->order_code)
@section('content')
<div class="container narrow">
  @if ($order->status !== 'cancelled')
  <div class="done-hero">
    <div class="done-icon"><x-icon name="circle-check" /></div>
    <h1>{{ $order->payment_status === 'paid' ? 'Thanh toán thành công' : 'Đặt hàng thành công' }}</h1>
    <p>Cảm ơn bạn đã mua sắm tại {{ config('shop.name') }}. Mã đơn hàng của bạn là <b class="code">{{ $order->order_code }}</b>.</p>
    @if ($order->isGuest())<p class="muted small">Hãy lưu lại mã đơn hàng. Bạn có thể xem lại đơn bất kỳ lúc nào ở mục <a href="{{ route('checkout.lookup') }}">Tra cứu đơn hàng</a>.</p>@endif
  </div>
  @endif

  @if ($bank && $order->status !== 'cancelled')
  <section class="panel qr-pay">
    <div class="qr-img">
      <img src="{{ $bank['qr'] }}" alt="Mã QR chuyển khoản cho đơn {{ $order->order_code }}" width="240" height="240">
      <span class="small muted">Hỗ trợ mọi ứng dụng ngân hàng và ví có VietQR</span>
    </div>
    <div class="qr-info">
      <h2><x-icon name="qr-code" /> Chuyển khoản qua mã QR</h2>
      <p class="muted">Mở ứng dụng ngân hàng, chọn quét mã QR. Số tiền và nội dung đã được điền sẵn.</p>
      <dl class="kv">
        <dt>Ngân hàng</dt><dd>{{ $bank['bank'] }}</dd>
        <dt>Số tài khoản</dt><dd><b>{{ $bank['account'] }}</b></dd>
        <dt>Chủ tài khoản</dt><dd>{{ $bank['holder'] }}</dd>
        <dt>Số tiền</dt><dd><b class="price">{{ money($order->total) }}</b></dd>
        <dt>Nội dung</dt><dd><b>{{ $bank['content'] }}</b></dd>
      </dl>
      <p class="note"><x-icon name="info" /> Đơn hàng được xác nhận sau khi cửa hàng nhận được tiền, thường trong vòng 15 phút trong giờ làm việc.
        Vui lòng chuyển khoản trước <b>{{ $order->created_at?->copy()->addHours((int) config('payments.bank_unpaid_ttl_hours'))->timezone('Asia/Ho_Chi_Minh')->format('H:i d/m/Y') }}</b>; quá hạn đơn sẽ tự hủy để trả hàng về kho.</p>
    </div>
  </section>
  @endif

  <section class="panel">
    @include('checkout._order', ['order' => $order, 'address' => $address, 'phone' => $phone])
  </section>
  <div class="center mt">
    @auth<a class="btn btn-outline" href="{{ route('account.orders') }}"><x-icon name="receipt" /> Đơn hàng của tôi</a>@endauth
    <a class="btn btn-primary" href="{{ route('shop.home') }}">Tiếp tục mua sắm</a>
  </div>
</div>
@endsection
