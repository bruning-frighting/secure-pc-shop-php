@extends('auth._layout')
@section('title', 'Đăng nhập')
@section('auth')
<h1>Đăng nhập</h1>
<p class="muted">Chưa có tài khoản? <a href="{{ route('auth.register') }}">Đăng ký ngay</a></p>
<form method="post" action="{{ route('auth.login.store') }}" novalidate>
  @csrf
  <input type="hidden" name="next" value="{{ old('next', request('next')) }}">
  @include('auth._field', ['name' => 'identifier', 'label' => 'Email hoặc số điện thoại', 'placeholder' => 'Email hoặc số điện thoại', 'autocomplete' => 'username'])
  @include('auth._field', ['name' => 'password', 'label' => 'Mật khẩu', 'type' => 'password', 'placeholder' => 'Mật khẩu', 'autocomplete' => 'current-password'])
  <div class="row-between"><span></span><a href="{{ route('auth.forgot_password') }}">Quên mật khẩu?</a></div>
  <button class="btn btn-primary btn-block btn-lg" type="submit">Đăng nhập</button>
</form>
<div class="divider"><span>hoặc</span></div>
<a class="btn btn-outline btn-block" href="{{ route('checkout.lookup') }}"><x-icon name="package-search"/> Tra cứu đơn hàng không cần đăng nhập</a>
@endsection
