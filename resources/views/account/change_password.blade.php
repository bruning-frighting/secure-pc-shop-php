@extends('account._layout')
@section('title', 'Đổi mật khẩu')
@section('account')
<div class="panel narrow">
  <h1>Đổi mật khẩu</h1>
  <form method="post" action="{{ route('account.change_password.store') }}" novalidate>
    @csrf
    @include('auth._field', ['name' => 'current_password', 'label' => 'Mật khẩu hiện tại', 'type' => 'password', 'autocomplete' => 'current-password'])
    <p class="help right"><a href="{{ route('auth.forgot_password') }}">Quên mật khẩu hiện tại?</a></p>
    @include('auth._field', ['name' => 'password', 'label' => 'Mật khẩu mới', 'type' => 'password', 'placeholder' => 'Ít nhất 10 ký tự', 'autocomplete' => 'new-password', 'help' => 'Gồm chữ hoa, chữ thường, chữ số và ký tự đặc biệt.'])
    <div class="pw-meter" data-pw-meter><span></span></div>
    @include('auth._field', ['name' => 'confirm', 'label' => 'Nhập lại mật khẩu mới', 'type' => 'password', 'autocomplete' => 'new-password'])
    <button class="btn btn-primary btn-block" type="submit">Đổi mật khẩu</button>
    <p class="help">Sau khi đổi mật khẩu, các thiết bị khác đang đăng nhập sẽ bị đăng xuất.</p>
  </form>
</div>
@endsection
