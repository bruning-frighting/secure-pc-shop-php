@extends('account._layout')
@section('title', 'Thiết lập ứng dụng xác thực')
@section('account')
<div class="panel">
  <h1>Thiết lập ứng dụng xác thực</h1>
  <div class="totp">
    <ol class="howto">
      <li><b>Cài ứng dụng</b> Google Authenticator hoặc Microsoft Authenticator trên điện thoại.</li>
      <li><b>Quét mã QR</b> bằng ứng dụng (chọn dấu + rồi "Quét mã QR"). Nếu không quét được, chọn "Nhập khóa thiết lập" và nhập khóa bên dưới.</li>
      <li><b>Nhập mã 6 số</b> đang hiển thị trong ứng dụng để hoàn tất.</li>
    </ol>
    <div class="qr-box">
      <img src="{{ $qr }}" alt="Mã QR thiết lập ứng dụng xác thực" width="210" height="210">
      <p class="label">Khóa thiết lập</p>
      <code class="secret">{{ $pretty }}</code>
      <button type="button" class="btn btn-sm btn-outline" data-copy="{{ str_replace(' ', '', $secret) }}"><x-icon name="copy"/> Sao chép</button>
    </div>
  </div>
  <form method="post" action="{{ route('account.totp_setup.store') }}" novalidate class="narrow">
    @csrf
    @include('auth._field', ['name' => 'code', 'label' => 'Mã xác thực', 'placeholder' => '______', 'autocomplete' => 'one-time-code', 'inputmode' => 'numeric'])
    @include('auth._field', ['name' => 'password', 'label' => 'Mật khẩu hiện tại', 'type' => 'password', 'autocomplete' => 'current-password'])
    <button class="btn btn-primary btn-block" type="submit">Kích hoạt</button>
  </form>
</div>
@endsection
