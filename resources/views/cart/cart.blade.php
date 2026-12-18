@extends('layouts.base')
@section('title', 'Giỏ hàng')
@section('content')
<div class="container">
  <nav class="crumbs"><a href="{{ route('shop.home') }}">Trang chủ</a><x-icon name="chevron-right" /><span>Giỏ hàng</span></nav>
  @if (count($lines) > 0)
  <h1 class="page-title">Giỏ hàng <span class="muted">({{ count($lines) }} sản phẩm)</span></h1>
  <div class="cart-layout">
    <section class="panel">
      <form method="post" action="{{ route('cart.update') }}" id="cart-form">
        @csrf
        <ul class="cart-list">
          @foreach ($lines as $line)
          @php($p = $line['product'])
          <li class="cart-item">
            <a class="cart-thumb" href="{{ route('shop.product', ['slug' => $p->slug]) }}"><x-shop.product-img :p="$p" /></a>
            <div class="cart-info">
              <a class="cart-name" href="{{ route('shop.product', ['slug' => $p->slug]) }}">{{ $p->name }}</a>
              <span class="muted small">Bảo hành {{ $p->warranty_months }} tháng @if ($p->stock <= 5) · Chỉ còn {{ $p->stock }} sản phẩm @endif</span>
              <div class="cart-unit"><strong>{{ money($p->price) }}</strong>@if ($p->old_price && $p->old_price > $p->price) <del>{{ money($p->old_price) }}</del>@endif</div>
            </div>
            <div class="qty" data-qty>
              <button type="button" data-step="-1" aria-label="Giảm"><x-icon name="minus" /></button>
              <input type="number" name="qty_{{ $p->id }}" value="{{ $line['qty'] }}" min="1" max="{{ $p->stock ? min(10, $p->stock) : 1 }}" inputmode="numeric" aria-label="Số lượng">
              <button type="button" data-step="1" aria-label="Tăng"><x-icon name="plus" /></button>
            </div>
            <div class="cart-total">{{ money($line['line_total']) }}</div>
            <button class="icon-btn ghost" type="submit" form="rm-{{ $p->id }}" title="Xóa khỏi giỏ" aria-label="Xóa {{ $p->name }}"><x-icon name="trash-2" /></button>
          </li>
          @endforeach
        </ul>
        <div class="cart-foot">
          <a href="{{ route('shop.home') }}" class="link"><x-icon name="arrow-left" /> Tiếp tục mua sắm</a>
          <button class="btn btn-outline" type="submit"><x-icon name="refresh-cw" /> Cập nhật giỏ hàng</button>
        </div>
      </form>
      @foreach ($lines as $line)
      <form method="post" action="{{ route('cart.remove', ['pid' => $line['product']->id]) }}" id="rm-{{ $line['product']->id }}" hidden>@csrf</form>
      @endforeach
    </section>
    <aside class="panel summary sticky">
      <h2>Tóm tắt đơn hàng</h2>
      <dl class="sum">
        <dt>Tạm tính</dt><dd>{{ money($subtotal) }}</dd>
        <dt>Phí vận chuyển</dt><dd>{{ $shipping ? money($shipping) : 'Miễn phí' }}</dd>
        <dt class="total">Tổng cộng</dt><dd class="total">{{ money($subtotal + $shipping) }}</dd>
      </dl>
      @if ($shipping)<p class="note-free"><x-icon name="truck" /> Mua thêm {{ money((int) config('payments.shipping.free_from') - $subtotal) }} để được miễn phí giao hàng</p>@endif
      <a class="btn btn-primary btn-block btn-lg" href="{{ route('checkout.checkout') }}">Tiến hành đặt hàng <x-icon name="arrow-right" /></a>
      @guest
      <p class="muted small center">Bạn có thể đặt hàng ngay không cần tài khoản, hoặc <a href="{{ route('auth.login', ['next' => route('checkout.checkout')]) }}">đăng nhập</a> để theo dõi đơn dễ hơn.</p>
      @endguest
      <ul class="trust">
        <li><x-icon name="shield-check" /> Thanh toán bảo mật</li>
        <li><x-icon name="rotate-ccw" /> Đổi trả trong 7 ngày</li>
        <li><x-icon name="badge-check" /> Hàng chính hãng 100%</li>
      </ul>
    </aside>
  </div>
  @else
  <div class="empty-state">
    <div class="empty-icon"><x-icon name="shopping-cart" /></div>
    <h1>Giỏ hàng của bạn đang trống</h1>
    <p class="muted">Hãy khám phá các sản phẩm laptop, PC và linh kiện đang có ưu đãi.</p>
    <a class="btn btn-primary btn-lg" href="{{ route('shop.home') }}">Tiếp tục mua sắm</a>
  </div>
  @endif
</div>
@endsection
