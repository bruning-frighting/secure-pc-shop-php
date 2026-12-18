@extends('account._layout')
@section('title', 'Xác minh số điện thoại')
@section('account')
@php
    $phoneChannel = strtoupper(config('security.phone_otp_channel', 'sms'));
    $sent = session()->has('verify_phone_otp');
@endphp
<div class="panel narrow">
  <div class="otp-head"><x-icon name="smartphone"/><h1>Xác minh số điện thoại</h1>
  <p class="muted">Chúng tôi sẽ gửi mã 6 số qua tin nhắn {{ $phoneChannel }} tới số <b>{{ $phoneMasked }}</b>.</p></div>
  <form method="post" action="{{ route('account.verify_phone.send') }}">
    @csrf
    <button class="btn {{ $sent ? 'btn-outline' : 'btn-primary' }} btn-block" type="submit"><x-icon name="send"/> {{ $sent ? 'Gửi lại mã' : 'Gửi mã qua ' . $phoneChannel }}</button>
  </form>
  @if ($sent)
  <form method="post" action="{{ route('account.verify_phone.store') }}" novalidate class="mt">
    @csrf
    @include('auth._field', ['name' => 'code', 'label' => 'Mã xác thực', 'placeholder' => '______', 'autocomplete' => 'one-time-code', 'inputmode' => 'numeric'])
    <button class="btn btn-primary btn-block" type="submit">Xác minh</button>
  </form>
  @endif
</div>
@endsection
