@extends('auth._layout')
@section('title', 'Xác minh email')
@section('auth')
<div class="otp-head"><x-icon name="mail"/><h1>Xác minh email</h1>
<p class="muted">Nhập mã 6 số chúng tôi vừa gửi tới <b>{{ $email }}</b>. Mã có hiệu lực trong 5 phút.</p></div>
<form method="post" action="{{ route('auth.verify_email.store') }}" novalidate>
  @csrf
  @include('auth._field', ['name' => 'code', 'label' => 'Mã xác thực', 'placeholder' => '______', 'autocomplete' => 'one-time-code', 'inputmode' => 'numeric'])
  <button class="btn btn-primary btn-block btn-lg" type="submit">Xác minh</button>
</form>
<form method="post" action="{{ route('auth.verify_email.resend') }}" class="center mt">
  @csrf
  <span class="muted">Không nhận được mã?</span> <button class="linkbtn" type="submit">Gửi lại mã</button>
</form>
@endsection
