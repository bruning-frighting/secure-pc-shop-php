@extends('layouts.admin')
@section('title', 'Tổng quan')
@section('heading', 'Tổng quan')
@section('content')
<p class="muted">Số liệu {{ $days }} ngày gần nhất.</p>
<div class="kpis">
  <div class="kpi"><span class="kpi-ic green"><x-icon name="circle-dollar-sign" /></span><div><small>Doanh thu đã thanh toán</small><b>{{ money($summary['revenue']) }}</b></div></div>
  <div class="kpi"><span class="kpi-ic blue"><x-icon name="receipt" /></span><div><small>Đơn hàng</small><b>{{ $summary['orders'] }}</b><em>{{ $summary['guest_orders'] }} đơn khách vãng lai</em></div></div>
  <div class="kpi"><span class="kpi-ic amber"><x-icon name="clock" /></span><div><small>Chờ xử lý</small><b>{{ $summary['waiting'] }}</b><em>{{ $summary['cancelled'] }} đơn đã hủy</em></div></div>
  <div class="kpi"><span class="kpi-ic violet"><x-icon name="users" /></span><div><small>Khách hàng</small><b>{{ $stats['customers'] }}</b><em>{{ $stats['products'] }} sản phẩm</em></div></div>
</div>
<div class="adm-grid">
  <section class="panel">
    <div class="panel-head"><h2>Đơn hàng mới</h2><a href="{{ route('admin.orders') }}" class="link">Xem tất cả <x-icon name="arrow-right" /></a></div>
    @if ($recent->isNotEmpty())
    <div class="table-wrap"><table class="table">
      <thead><tr><th>Mã đơn</th><th>Khách hàng</th><th>Thời gian</th><th class="r">Tổng tiền</th><th>Trạng thái</th></tr></thead>
      <tbody>@foreach ($recent as $o)<tr>
        <td><a href="{{ route('admin.order_detail', ['code' => $o->order_code]) }}"><b>{{ $o->order_code }}</b></a></td>
        <td>{{ $o->recipient_name }}@if ($o->isGuest()) <span class="badge badge-muted">Vãng lai</span>@endif</td>
        <td class="nowrap">{{ $o->created_at->format('H:i d/m') }}</td>
        <td class="r">{{ money($o->total) }}</td>
        <td>@include('admin._partials.status_badge', ['order' => $o])</td>
      </tr>@endforeach</tbody>
    </table></div>
    @else
    <p class="muted">Chưa có đơn hàng.</p>
    @endif
  </section>
  <div class="stack">
    <section class="panel">
      <div class="panel-head"><h2>Sắp hết hàng <span class="badge badge-warn">{{ $stats['low_stock'] }}</span></h2><a href="{{ route('admin.products', ['trang_thai' => 'sap-het']) }}" class="link">Xem</a></div>
      <ul class="list-rows">
        @forelse ($lowStock as $p)
        <li><a href="{{ route('admin.product_edit', ['pid' => $p->id]) }}">{{ $p->name }}</a><span class="badge {{ $p->stock === 0 ? 'badge-danger' : 'badge-warn' }}">còn {{ $p->stock }}</span></li>
        @empty
        <li class="muted">Tồn kho ổn định.</li>
        @endforelse
      </ul>
    </section>
    <section class="panel">
      <div class="panel-head"><h2>Bán chạy</h2></div>
      <ol class="list-rows rank">
        @forelse ($topProducts as $row)
        <li><span>{{ $row->product_name }}</span><b>{{ $row->qty }}</b></li>
        @empty
        <li class="muted">Chưa có dữ liệu.</li>
        @endforelse
      </ol>
    </section>
    <section class="panel">
      <div class="panel-head"><h2>Bảo mật 24 giờ qua</h2><a href="{{ route('admin.logs') }}" class="link">Nhật ký</a></div>
      <p class="sec-stat"><x-icon name="shield-alert" /> <b>{{ $stats['failed_logins'] }}</b> lần đăng nhập sai</p>
    </section>
  </div>
</div>
@endsection
