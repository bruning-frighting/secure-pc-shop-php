@extends('auth._layout')
@section('title', 'Xác thực đăng nhập')
@section('auth')
@php
    $icons = ['passkey' => 'fingerprint', 'totp' => 'smartphone', 'sms' => 'phone', 'email' => 'mail'];
    $phoneChannel = strtoupper(config('security.phone_otp_channel', 'sms'));
    $sent = $otpSent;
@endphp
<div class="otp-head"><x-icon name="shield-check"/><h1>Xác thực 2 lớp</h1>
<p class="muted">Để bảo vệ tài khoản, vui lòng xác nhận đây là bạn.</p></div>
@if (count($methods) > 1)
<div class="method-tabs">
  @foreach ($methods as $m)
  <a href="{{ route('auth.login_2fa', ['cach' => $m]) }}" class="{{ $m === $method ? 'active' : '' }}"><x-icon :name="$icons[$m]"/> {{ $labels[$m] }}</a>
  @endforeach
</div>
@endif

@if ($method === 'passkey')
  <p>Dùng vân tay, khuôn mặt, mã PIN của thiết bị hoặc khóa bảo mật USB đã đăng ký với tài khoản.</p>
  <button class="btn btn-primary btn-block btn-lg" type="button" data-passkey-login data-begin="{{ route('auth.passkey_login_begin') }}" data-finish="{{ route('auth.passkey_login_finish') }}"><x-icon name="fingerprint"/> Xác thực bằng khóa bảo mật</button>
  <p class="error" data-passkey-error hidden></p>
@elseif ($method === 'totp')
  <p>Mở ứng dụng Google Authenticator hoặc Microsoft Authenticator và nhập mã 6 số đang hiển thị.</p>
  <form method="post" action="{{ route('auth.login_2fa.store') }}" novalidate>
    @csrf
    @include('auth._field', ['name' => 'code', 'label' => 'Mã xác thực', 'placeholder' => '______', 'autocomplete' => 'one-time-code', 'inputmode' => 'numeric'])
    <button class="btn btn-primary btn-block btn-lg" type="submit">Xác nhận</button>
  </form>
@else
  <p>Chúng tôi sẽ gửi mã 6 số {{ $method === 'email' ? 'tới email' : 'qua ' . $phoneChannel . ' tới số điện thoại' }} <b>{{ $targets[$method] ?? '' }}</b>.</p>
  <form method="post" action="{{ route('auth.login_2fa.send') }}">
    @csrf
    <input type="hidden" name="method" value="{{ $method }}">
    <button class="btn {{ $sent ? 'btn-outline' : 'btn-primary' }} btn-block" type="submit"><x-icon name="send"/> {{ $sent ? 'Gửi lại mã' : 'Gửi mã xác thực' }}</button>
  </form>
  @if ($sent)
  <form method="post" action="{{ route('auth.login_2fa.store') }}" novalidate class="mt">
    @csrf
    @include('auth._field', ['name' => 'code', 'label' => 'Mã xác thực', 'placeholder' => '______', 'autocomplete' => 'one-time-code', 'inputmode' => 'numeric'])
    <button class="btn btn-primary btn-block btn-lg" type="submit">Xác nhận</button>
  </form>
  @endif
@endif
<p class="center mt"><a href="{{ route('auth.login') }}">Quay lại đăng nhập</a></p>
@endsection
