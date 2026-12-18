@extends('account._layout')
@section('title', 'Thông tin cá nhân')
@section('account')
<div class="panel">
  <h1>Thông tin cá nhân</h1>
  <form method="post" action="{{ route('account.profile.store') }}" novalidate>
    @csrf
    <div class="grid-2">
      @include('auth._field', ['name' => 'full_name', 'label' => 'Họ và tên', 'value' => $user->full_name, 'autocomplete' => 'name'])
      <div class="field">
        <span class="label">Email</span>
        <div class="input static">{{ $user->email }} @if ($user->email_verified)<span class="badge badge-ok"><x-icon name="check"/> Đã xác minh</span>@endif</div>
      </div>
    </div>
    <div class="grid-2">
      @include('auth._field', ['name' => 'phone', 'label' => 'Số điện thoại', 'type' => 'tel', 'value' => $phoneMasked, 'placeholder' => '0912345678', 'autocomplete' => 'tel', 'inputmode' => 'tel'])
      <div class="field">
        <span class="label">Trạng thái số điện thoại</span>
        @if ($user->phone_verified)
          <div class="input static"><span class="badge badge-ok"><x-icon name="check"/> Đã xác minh</span></div>
        @else
          <a class="btn btn-outline" href="{{ route('account.verify_phone') }}"><x-icon name="smartphone"/> Xác minh số điện thoại</a>
        @endif
      </div>
    </div>
    <h2>Địa chỉ nhận hàng mặc định</h2>
    @include('account._address')
    <button class="btn btn-primary" type="submit">Lưu thay đổi</button>
  </form>
</div>
@endsection
