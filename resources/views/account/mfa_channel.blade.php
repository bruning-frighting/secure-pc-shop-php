@extends('account._layout')
@section('title', 'Bật mã qua ' . ($channel === 'email' ? 'email' : strtoupper(config('security.phone_otp_channel', 'sms'))))
@section('account')
@php
    $phoneChannel = strtoupper(config('security.phone_otp_channel', 'sms'));
    $sent = session('enable_mfa_otp.channel') === $channel;
@endphp
<div class="panel narrow">
  <div class="otp-head"><x-icon name="{{ $channel === 'email' ? 'mail' : 'phone' }}"/>
  <h1>Nhận mã đăng nhập qua {{ $channel === 'email' ? 'email' : $phoneChannel }}</h1>
  <p class="muted">Để bật, hãy xác nhận bạn nhận được mã gửi tới <b>{{ $masked }}</b>.</p></div>
  <form method="post" action="{{ route('account.mfa_channel.send', ['channel' => $channel]) }}">
    @csrf
    <button class="btn {{ $sent ? 'btn-outline' : 'btn-primary' }} btn-block" type="submit"><x-icon name="send"/> {{ $sent ? 'Gửi lại mã' : 'Gửi mã xác thực' }}</button>
  </form>
  @if ($sent)
  <form method="post" action="{{ route('account.mfa_channel.confirm', ['channel' => $channel]) }}" novalidate class="mt">
    @csrf
    @include('auth._field', ['name' => 'code', 'label' => 'Mã xác thực', 'placeholder' => '______', 'autocomplete' => 'one-time-code', 'inputmode' => 'numeric'])
    <button class="btn btn-primary btn-block" type="submit">Xác nhận và bật</button>
  </form>
  @endif
</div>
@endsection
