@extends('layouts.base')
@section('title', 'Tra cứu đơn hàng')
@section('content')
<div class="container">
  <div class="auth-card">
    <div class="otp-head"><x-icon name="package-search" /><h1>Tra cứu đơn hàng</h1>
      <p class="muted">Nhập mã đơn hàng và số điện thoại đã dùng khi đặt. Chúng tôi sẽ gửi mã xác thực tới email đặt hàng để bảo vệ thông tin của bạn.</p></div>
    <form method="post" action="{{ route('checkout.lookup') }}" novalidate>
      @csrf
      <x-shop.field name="order_code" label="Mã đơn hàng" placeholder="PCXXXXXXXXXX" autocomplete="off" />
      <x-shop.field name="phone" label="Số điện thoại đặt hàng" placeholder="09xx xxx xxx" autocomplete="tel" inputmode="tel" />
      <button class="btn btn-primary btn-block btn-lg" type="submit">Tiếp tục</button>
    </form>
    <p class="center muted mt">Đơn hàng đặt bằng tài khoản? <a href="{{ route('auth.login', ['next' => route('account.orders')]) }}">Đăng nhập</a> để xem.</p>
  </div>
</div>
@endsection
