@extends('layouts.base')
@section('title', 'Xác thực tra cứu đơn hàng')
@section('content')
<div class="container">
  <div class="auth-card">
    <div class="otp-head"><x-icon name="mail" /><h1>Nhập mã xác thực</h1>
      <p class="muted">Nếu thông tin đơn hàng chính xác, mã 6 số đã được gửi tới <b>{{ $target }}</b>. Mã có hiệu lực trong 5 phút.</p></div>
    <form method="post" action="{{ route('checkout.lookup_verify') }}" novalidate>
      @csrf
      <x-shop.field name="code" label="Mã xác thực" placeholder="______" autocomplete="one-time-code" inputmode="numeric" />
      <button class="btn btn-primary btn-block btn-lg" type="submit">Xem đơn hàng</button>
    </form>
    <p class="center muted mt"><a href="{{ route('checkout.lookup') }}"><x-icon name="arrow-left" /> Nhập lại thông tin</a></p>
  </div>
</div>
@endsection
