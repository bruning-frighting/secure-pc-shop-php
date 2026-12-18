@extends('account._layout')
@section('title', 'Bảo mật đăng nhập')
@section('account')
@php
    $phoneChannel = strtoupper(config('security.phone_otp_channel', 'sms'));
@endphp
<div class="panel">
  <h1>Bảo mật đăng nhập</h1>
  <div class="sec-row">
    <div class="sec-ic"><x-icon name="key-round"/></div>
    <div class="sec-body"><b>Mật khẩu</b><span>Đổi lần cuối: {{ $user->password_changed_at?->format('d/m/Y') ?? 'chưa rõ' }}</span></div>
    <a class="btn btn-outline" href="{{ route('account.change_password') }}">Đổi mật khẩu</a>
  </div>
</div>

<div class="panel">
  <h2>Xác thực 2 lớp</h2>
  <p class="muted">Sau khi nhập mật khẩu, bạn cần xác nhận thêm một bước. Kẻ gian có biết mật khẩu cũng không đăng nhập được.
  @if ($user->has_mfa)<span class="badge badge-ok"><x-icon name="shield-check"/> Đang bật</span>@else<span class="badge badge-warn">Chưa bật</span>@endif</p>

  <div class="sec-row">
    <div class="sec-ic"><x-icon name="fingerprint"/></div>
    <div class="sec-body"><b>Khóa bảo mật / passkey <span class="badge badge-info">An toàn nhất</span></b>
      <span>Đăng nhập bằng vân tay, khuôn mặt, mã PIN của máy (Windows Hello, Touch ID) hoặc khóa USB. Máy chủ chỉ lưu khóa công khai, chống được trang web lừa đảo.</span>
      @foreach ($passkeys as $k)
        <div class="passkey"><x-icon name="key"/> <b>{{ $k->name }}</b> <span class="muted">thêm ngày {{ $k->created_at?->format('d/m/Y') }} @if ($k->last_used_at), dùng lần cuối {{ $k->last_used_at->format('d/m/Y') }} @endif</span>
          <form method="post" action="{{ route('account.passkey.remove', ['cid' => $k->id]) }}" class="inline-confirm" data-confirm-password>
            @csrf
            <input type="password" name="password" class="input sm" placeholder="Mật khẩu để gỡ" required autocomplete="current-password">
            <button class="btn btn-sm btn-danger-outline" type="submit">Gỡ</button>
          </form>
        </div>
      @endforeach
    </div>
    <div class="sec-act">
      <input class="input sm" type="text" maxlength="60" placeholder="Tên khóa, vd: Laptop của tôi" data-passkey-name>
      <input class="input sm" type="password" maxlength="128" placeholder="Mật khẩu để thêm" autocomplete="current-password" data-passkey-password>
      <button class="btn btn-primary" type="button" data-passkey-register data-begin="{{ route('passkey.register_begin') }}" data-finish="{{ route('passkey.register_finish') }}"><x-icon name="plus"/> Thêm khóa</button>
      <p class="error" data-passkey-error hidden></p>
    </div>
  </div>

  <div class="sec-row">
    <div class="sec-ic"><x-icon name="smartphone"/></div>
    <div class="sec-body"><b>Ứng dụng xác thực</b><span>Google Authenticator, Microsoft Authenticator... tạo mã 6 số mới mỗi 30 giây, hoạt động cả khi không có mạng.</span></div>
    <div class="sec-act">
      @if ($user->totp_enabled)
        <span class="badge badge-ok">Đang bật</span>
        <form method="post" action="{{ route('account.totp_disable') }}" class="inline-confirm">
          @csrf
          <input type="password" name="password" class="input sm" placeholder="Mật khẩu để tắt" required autocomplete="current-password">
          <button class="btn btn-sm btn-danger-outline" type="submit">Tắt</button>
        </form>
      @else
        <a class="btn btn-outline" href="{{ route('account.totp_setup') }}">Thiết lập</a>
      @endif
    </div>
  </div>

  <div class="sec-row">
    <div class="sec-ic"><x-icon name="phone"/></div>
    <div class="sec-body"><b>Mã qua tin nhắn {{ $phoneChannel }}</b><span>{{ $phoneMasked ? 'Gửi mã tới số ' . $phoneMasked . '.' : 'Bạn chưa cập nhật số điện thoại.' }}</span></div>
    <div class="sec-act">
      @if ($user->mfa_sms && $user->phone_verified)
        <span class="badge badge-ok">Đang bật</span>
        <form method="post" action="{{ route('account.mfa_channel.disable', ['channel' => 'sms']) }}" class="inline-confirm">
          @csrf
          <input type="password" name="password" class="input sm" placeholder="Mật khẩu để tắt" required autocomplete="current-password">
          <button class="btn btn-sm btn-danger-outline" type="submit">Tắt</button>
        </form>
      @else
        <a class="btn btn-outline" href="{{ route('account.mfa_channel', ['channel' => 'sms']) }}">Bật</a>
      @endif
    </div>
  </div>

  <div class="sec-row">
    <div class="sec-ic"><x-icon name="mail"/></div>
    <div class="sec-body"><b>Mã qua email</b><span>Gửi mã tới {{ $emailMasked }}.</span></div>
    <div class="sec-act">
      @if ($user->mfa_email)
        <span class="badge badge-ok">Đang bật</span>
        <form method="post" action="{{ route('account.mfa_channel.disable', ['channel' => 'email']) }}" class="inline-confirm">
          @csrf
          <input type="password" name="password" class="input sm" placeholder="Mật khẩu để tắt" required autocomplete="current-password">
          <button class="btn btn-sm btn-danger-outline" type="submit">Tắt</button>
        </form>
      @else
        <a class="btn btn-outline" href="{{ route('account.mfa_channel', ['channel' => 'email']) }}">Bật</a>
      @endif
    </div>
  </div>
</div>

<div class="panel">
  <h2>Phiên đăng nhập</h2>
  <div class="sec-row">
    <div class="sec-ic"><x-icon name="log-out"/></div>
    <div class="sec-body"><b>Đăng xuất khỏi tất cả thiết bị</b><span>Dùng khi bạn nghi ngờ tài khoản bị người khác đăng nhập, hoặc quên đăng xuất ở máy tính công cộng.</span></div>
    <form method="post" action="{{ route('account.logout_all') }}">@csrf<button class="btn btn-danger-outline" type="submit">Đăng xuất tất cả</button></form>
  </div>
</div>
@endsection
