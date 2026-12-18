@extends('auth._layout')
@section('title', 'Đặt lại mật khẩu')
@section('auth')
<div class="otp-head"><x-icon name="key-round"/><h1>Đặt lại mật khẩu</h1>
<p class="muted">Nếu thông tin bạn nhập khớp với một tài khoản, mã 6 số đã được gửi tới <b>{{ $target }}</b>. Mã có hiệu lực trong 5 phút.</p></div>
<form method="post" action="{{ route('auth.reset_password.store') }}" novalidate>
  @csrf
  @include('auth._field', ['name' => 'code', 'label' => 'Mã xác thực', 'placeholder' => '______', 'autocomplete' => 'one-time-code', 'inputmode' => 'numeric'])
  @include('auth._field', ['name' => 'password', 'label' => 'Mật khẩu mới', 'type' => 'password', 'placeholder' => 'Ít nhất 10 ký tự', 'autocomplete' => 'new-password', 'help' => 'Gồm chữ hoa, chữ thường, chữ số và ký tự đặc biệt.'])
  @include('auth._field', ['name' => 'confirm', 'label' => 'Nhập lại mật khẩu mới', 'type' => 'password', 'placeholder' => 'Nhập lại mật khẩu mới', 'autocomplete' => 'new-password'])
  <button class="btn btn-primary btn-block btn-lg" type="submit">Đặt mật khẩu mới</button>
</form>
<p class="center mt"><a href="{{ route('auth.forgot_password') }}">Gửi lại mã</a></p>
@endsection
