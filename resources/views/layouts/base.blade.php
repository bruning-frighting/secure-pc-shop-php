<!doctype html>
<html lang="vi">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="csrf-token" content="{{ csrf_token() }}">
  <title>@yield('title', 'Máy tính, laptop, linh kiện chính hãng') | {{ $shop['name'] }}</title>
  <meta name="description" content="{{ $shop['name'] }} - laptop, máy tính, linh kiện, phụ kiện chính hãng, giao hàng toàn quốc.">
  <link rel="stylesheet" href="{{ asset('css/fonts.css') }}">
  <link rel="stylesheet" href="{{ asset('css/style.css') }}">
  <link rel="icon" href="{{ asset('img/logo.svg') }}" type="image/svg+xml">
</head>
<body>
<div class="topbar">
  <div class="container topbar-row">
    <span><x-icon name="truck" /> Miễn phí giao hàng cho đơn từ {{ money($shop['free_ship']) }}</span>
    <span class="hide-sm"><x-icon name="badge-check" /> Hàng chính hãng, bảo hành tận nơi</span>
    <span class="hide-sm"><x-icon name="rotate-ccw" /> Đổi trả trong 7 ngày</span>
    @if ($shop['hotline'])<span><x-icon name="phone" /> {{ $shop['hotline'] }}</span>@endif
  </div>
</div>
<header class="header">
  <div class="container header-row">
    <button class="icon-btn menu-btn" type="button" data-menu-toggle aria-label="Danh mục"><x-icon name="menu" /></button>
    <a class="logo" href="{{ route('shop.home') }}" aria-label="{{ $shop['name'] }} - Trang chủ">
      <img src="{{ asset('img/logo.svg') }}" alt="" width="36" height="36"><span>Secure<b>PC</b></span>
    </a>
    <form class="search" action="{{ route('shop.search') }}" method="get" role="search">
      <x-icon name="search" />
      <input type="search" name="q" maxlength="100" placeholder="Tìm laptop, màn hình, linh kiện..." value="{{ request()->routeIs('shop.search') ? request('q', '') : '' }}" aria-label="Tìm kiếm sản phẩm">
      <button type="submit">Tìm kiếm</button>
    </form>
    <nav class="header-actions">
      <a href="{{ route('checkout.lookup') }}" class="hact hide-sm"><x-icon name="package-search" /><span>Tra cứu<br><b>đơn hàng</b></span></a>
      @auth
        @php($me = auth()->user())
        <div class="dropdown">
          <button class="hact" type="button" data-dropdown><x-icon name="circle-user" /><span>Xin chào<br><b>{{ $me->is_admin ? 'Quản trị' : last(explode(' ', $me->full_name)) }}</b></span></button>
          <div class="dropdown-menu">
            @if ($me->is_admin)
              <a href="{{ route('admin.dashboard') }}"><x-icon name="layout-dashboard" /> Trang quản trị</a>
            @else
              <a href="{{ route('account.profile') }}"><x-icon name="user" /> Thông tin tài khoản</a>
              <a href="{{ route('account.orders') }}"><x-icon name="receipt" /> Đơn hàng của tôi</a>
            @endif
            <a href="{{ route('account.security') }}"><x-icon name="shield-check" /> Bảo mật đăng nhập</a>
            <form method="post" action="{{ route('auth.logout') }}">
              @csrf
              <button type="submit"><x-icon name="log-out" /> Đăng xuất</button>
            </form>
          </div>
        </div>
      @else
        <a href="{{ route('auth.login') }}" class="hact"><x-icon name="circle-user" /><span>Đăng nhập<br><b>Đăng ký</b></span></a>
      @endauth
      @if (! (auth()->check() && auth()->user()->is_admin))
      <a href="{{ route('cart.view') }}" class="hact cart"><x-icon name="shopping-cart" /><span class="cart-count" data-count="{{ $cartCount }}">{{ $cartCount }}</span><span class="hide-sm">Giỏ hàng</span></a>
      @endif
    </nav>
  </div>
  @if ($navCategories->isNotEmpty())
  <nav class="catbar" data-menu>
    <div class="container catbar-row">
      @foreach ($navCategories as $c)
        <a href="{{ route('shop.category', ['slug' => $c->slug]) }}" class="{{ request()->route('slug') === $c->slug ? 'active' : '' }}"><x-icon :name="$c->icon" /><span>{{ $c->name }}</span></a>
      @endforeach
    </div>
  </nav>
  @endif
</header>

<main class="main">
  <div class="container"><x-flashes /></div>
  @yield('content')
</main>

<section class="services">
  <div class="container services-row">
    <div><x-icon name="badge-check" /><p><b>100% chính hãng</b><span>Đầy đủ hóa đơn VAT</span></p></div>
    <div><x-icon name="truck" /><p><b>Giao hàng toàn quốc</b><span>Kiểm tra hàng trước khi nhận</span></p></div>
    <div><x-icon name="rotate-ccw" /><p><b>Đổi trả 7 ngày</b><span>Lỗi là đổi mới</span></p></div>
    <div><x-icon name="shield-check" /><p><b>Thanh toán an toàn</b><span>Kết nối mã hóa, không lưu thẻ</span></p></div>
  </div>
</section>

<footer class="footer">
  <div class="container footer-grid">
    <div>
      <a class="logo logo-light" href="{{ route('shop.home') }}"><img src="{{ asset('img/logo.svg') }}" alt="" width="32" height="32"><span>Secure<b>PC</b></span></a>
      <p>Hệ thống bán lẻ máy tính, laptop, linh kiện và phụ kiện công nghệ chính hãng.</p>
      @if ($shop['address'])<p><x-icon name="map-pin" /> {{ $shop['address'] }}</p>@endif
      @if ($shop['hotline'])<p><x-icon name="phone" /> {{ $shop['hotline'] }}</p>@endif
      @if ($shop['email'])<p><x-icon name="mail" /> {{ $shop['email'] }}</p>@endif
    </div>
    <div>
      <h4>Danh mục</h4>
      @foreach ($navCategories->take(6) as $c)<a href="{{ route('shop.category', ['slug' => $c->slug]) }}">{{ $c->name }}</a>@endforeach
    </div>
    <div>
      <h4>Hỗ trợ khách hàng</h4>
      <a href="{{ route('checkout.lookup') }}">Tra cứu đơn hàng</a>
      <a href="{{ route('shop.returns') }}">Chính sách đổi trả, bảo hành</a>
      <a href="{{ route('shop.privacy') }}">Chính sách bảo mật</a>
      <a href="{{ route('shop.terms') }}">Điều khoản sử dụng</a>
      <a href="{{ route('shop.credits') }}">Nguồn hình ảnh</a>
    </div>
    <div>
      <h4>Tài khoản</h4>
      @auth
        @if (auth()->user()->is_admin)
          <a href="{{ route('admin.dashboard') }}">Trang quản trị</a>
          <a href="{{ route('account.security') }}">Bảo mật tài khoản</a>
        @else
          <a href="{{ route('account.profile') }}">Thông tin cá nhân</a>
          <a href="{{ route('account.orders') }}">Đơn hàng của tôi</a>
          <a href="{{ route('account.security') }}">Bảo mật đăng nhập</a>
        @endif
      @else
        <a href="{{ route('auth.login') }}">Đăng nhập</a>
        <a href="{{ route('auth.register') }}">Đăng ký tài khoản</a>
        <a href="{{ route('auth.forgot_password') }}">Quên mật khẩu</a>
      @endauth
    </div>
  </div>
  <div class="container copyright">© {{ $shop['name'] }}. Mọi quyền được bảo lưu.</div>
</footer>
<script src="{{ asset('js/app.js') }}" nonce="{{ $cspNonce }}" defer></script>
@stack('scripts')
</body>
</html>
