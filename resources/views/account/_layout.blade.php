@php
    $me = auth()->user();
    $route = request()->route()?->getName() ?? '';
    $profileActive = in_array($route, ['account.profile', 'account.verify_phone'], true);
    $ordersActive = in_array($route, ['account.orders', 'account.order_detail'], true);
    $securityActive = str_starts_with($route, 'account.') && ! $profileActive && ! $ordersActive;
@endphp
@extends($me->is_admin ? 'layouts.admin' : 'layouts.base')
@section('content')
@if ($me->is_admin)
<div class="adm-account">@yield('account')</div>
@else
<div class="container">
  <div class="account">
    <aside class="side-nav">
      <div class="side-user"><x-icon name="circle-user"/><div><b>{{ $me->full_name }}</b><span>{{ $me->email }}</span></div></div>
      <a href="{{ route('account.profile') }}" class="{{ $profileActive ? 'active' : '' }}"><x-icon name="user"/> Thông tin cá nhân</a>
      <a href="{{ route('account.orders') }}" class="{{ $ordersActive ? 'active' : '' }}"><x-icon name="receipt"/> Đơn hàng của tôi</a>
      <a href="{{ route('account.security') }}" class="{{ $securityActive ? 'active' : '' }}"><x-icon name="shield-check"/> Bảo mật đăng nhập</a>
      <form method="post" action="{{ route('auth.logout') }}">
        @csrf
        <button type="submit"><x-icon name="log-out"/> Đăng xuất</button>
      </form>
    </aside>
    <section class="account-main">@yield('account')</section>
  </div>
</div>
@endif
@endsection
