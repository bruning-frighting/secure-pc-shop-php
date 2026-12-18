@extends('auth._layout')
@section('title', 'Đăng ký tài khoản')
@section('auth')
<h1>Tạo tài khoản</h1>
<p class="muted">Đã có tài khoản? <a href="{{ route('auth.login') }}">Đăng nhập</a></p>
<form method="post" action="{{ route('auth.register.store') }}" novalidate>
  @csrf
  @include('auth._field', ['name' => 'full_name', 'label' => 'Họ và tên', 'placeholder' => 'Nguyễn Văn A', 'autocomplete' => 'name'])
  <div class="grid-2">
    @include('auth._field', ['name' => 'email', 'label' => 'Email', 'type' => 'email', 'placeholder' => 'ban@gmail.com', 'autocomplete' => 'email'])
    @include('auth._field', ['name' => 'phone', 'label' => 'Số điện thoại', 'type' => 'tel', 'placeholder' => '0912345678', 'autocomplete' => 'tel', 'inputmode' => 'tel'])
  </div>
  @include('auth._field', ['name' => 'password', 'label' => 'Mật khẩu', 'type' => 'password', 'placeholder' => 'Ít nhất 10 ký tự', 'autocomplete' => 'new-password', 'help' => 'Gồm chữ hoa, chữ thường, chữ số và ký tự đặc biệt.'])
  <div class="pw-meter" data-pw-meter><span></span></div>
  @include('auth._field', ['name' => 'confirm', 'label' => 'Nhập lại mật khẩu', 'type' => 'password', 'placeholder' => 'Nhập lại mật khẩu', 'autocomplete' => 'new-password'])
  <div class="hp" aria-hidden="true"><input type="text" name="website" tabindex="-1" autocomplete="off" value=""></div>
  <label class="check{{ $errors->has('agree') ? ' has-error' : '' }}"><input type="checkbox" name="agree" value="1" @checked(old('agree'))> <span>Tôi đồng ý với <a href="{{ route('shop.terms') }}" target="_blank">Điều khoản sử dụng</a> và <a href="{{ route('shop.privacy') }}" target="_blank">Chính sách bảo mật</a></span></label>
  @error('agree')<p class="error">{{ $message }}</p>@enderror
  <button class="btn btn-primary btn-block btn-lg" type="submit">Đăng ký</button>
  <p class="help center">Chúng tôi sẽ gửi mã xác thực tới email của bạn để kích hoạt tài khoản.</p>
</form>
@endsection
