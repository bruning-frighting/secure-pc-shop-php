@extends('layouts.base')
@section('content')
<div class="container">
  <div class="auth">
    <div class="auth-side">
      <h2>@yield('side_title', 'Mua sắm an tâm tại ' . config('shop.name'))</h2>
      <ul>
        <li><x-icon name="package-search"/> Theo dõi đơn hàng mọi lúc</li>
        <li><x-icon name="map-pin"/> Lưu địa chỉ, đặt hàng nhanh hơn</li>
        <li><x-icon name="shield-check"/> Bảo vệ tài khoản bằng xác thực 2 lớp</li>
        <li><x-icon name="gift"/> Nhận ưu đãi dành riêng cho thành viên</li>
      </ul>
    </div>
    <div class="auth-card">@yield('auth')</div>
  </div>
</div>
@endsection
