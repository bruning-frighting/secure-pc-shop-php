@extends('auth._layout')
@section('title', 'Quên mật khẩu')
@section('auth')
<div class="otp-head"><x-icon name="key-round"/><h1>Quên mật khẩu</h1>
<p class="muted">Nhập email hoặc số điện thoại đã đăng ký. Chúng tôi sẽ gửi mã xác thực để bạn đặt mật khẩu mới.</p></div>
<form method="post" action="{{ route('auth.forgot.store') }}" novalidate>
  @csrf
  @include('auth._field', ['name' => 'identifier', 'label' => 'Email hoặc số điện thoại', 'placeholder' => 'Email hoặc số điện thoại', 'autocomplete' => 'username'])
  <button class="btn btn-primary btn-block btn-lg" type="submit">Gửi mã xác thực</button>
</form>
<p class="center mt"><a href="{{ route('auth.login') }}">Quay lại đăng nhập</a></p>
@endsection
