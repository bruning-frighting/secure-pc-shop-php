<!doctype html>
<html lang="vi">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="robots" content="noindex, nofollow">
  <meta name="csrf-token" content="{{ csrf_token() }}">
  <title>@yield('title', 'Quản trị') | {{ config('shop.name') }} Admin</title>
  <link rel="stylesheet" href="{{ asset('css/fonts.css') }}">
  <link rel="stylesheet" href="{{ asset('css/style.css') }}">
  <link rel="icon" href="{{ asset('img/logo.svg') }}" type="image/svg+xml">
</head>
<body class="admin-body">
@php($ep = request()->route()?->getName() ?? '')
<aside class="adm-side" data-menu>
  <a class="logo logo-light" href="{{ route('admin.dashboard') }}"><img src="{{ asset('img/logo.svg') }}" alt="" width="32" height="32"><span>Secure<b>PC</b> <small>Admin</small></span></a>
  <nav class="adm-nav">
    <span class="adm-group">Bán hàng</span>
    <a href="{{ route('admin.dashboard') }}" class="{{ $ep === 'admin.dashboard' ? 'active' : '' }}"><x-icon name="layout-dashboard" /> Tổng quan</a>
    <a href="{{ route('admin.orders') }}" class="{{ str_starts_with($ep, 'admin.order') ? 'active' : '' }}"><x-icon name="receipt" /> Đơn hàng</a>
    <a href="{{ route('admin.users') }}" class="{{ str_starts_with($ep, 'admin.user') ? 'active' : '' }}"><x-icon name="users" /> Khách hàng</a>
    <span class="adm-group">Sản phẩm</span>
    <a href="{{ route('admin.products') }}" class="{{ in_array($ep, ['admin.products', 'admin.product_edit', 'admin.product_update'], true) ? 'active' : '' }}"><x-icon name="boxes" /> Tất cả sản phẩm</a>
    <a href="{{ route('admin.product_new') }}" class="{{ $ep === 'admin.product_new' ? 'active' : '' }}"><x-icon name="plus" /> Thêm sản phẩm</a>
    <a href="{{ route('admin.categories') }}" class="{{ str_starts_with($ep, 'admin.categor') ? 'active' : '' }}"><x-icon name="layers" /> Danh mục</a>
    <span class="adm-group">Hệ thống</span>
    <a href="{{ route('admin.logs') }}" class="{{ $ep === 'admin.logs' ? 'active' : '' }}"><x-icon name="scroll-text" /> Nhật ký bảo mật</a>
    <a href="{{ route('account.security') }}"><x-icon name="shield-check" /> Bảo mật tài khoản</a>
    <a href="{{ route('shop.home') }}" target="_blank" rel="noopener"><x-icon name="store" /> Xem cửa hàng <x-icon name="external-link" class="ic-xs" /></a>
  </nav>
</aside>
<div class="adm-main">
  <header class="adm-top">
    <button class="icon-btn menu-btn" type="button" data-menu-toggle aria-label="Menu"><x-icon name="menu" /></button>
    <h1 class="adm-title">@yield('heading')</h1>
    <div class="dropdown">
      <button class="adm-user" type="button" data-dropdown><x-icon name="circle-user" /><span><b>{{ auth()->user()->full_name }}</b><small>Quản trị viên</small></span><x-icon name="chevron-down" class="ic-xs" /></button>
      <div class="dropdown-menu right">
        <a href="{{ route('account.security') }}"><x-icon name="shield-check" /> Bảo mật tài khoản</a>
        <form method="post" action="{{ route('auth.logout') }}">
          @csrf
          <button type="submit"><x-icon name="log-out" /> Đăng xuất</button>
        </form>
      </div>
    </div>
  </header>
  <div class="adm-content">
    <x-flashes />
    @yield('content')
  </div>
</div>
<script src="{{ asset('js/app.js') }}" defer></script>
</body>
</html>
