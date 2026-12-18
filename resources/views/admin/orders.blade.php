@extends('layouts.admin')
@section('title', 'Đơn hàng')
@section('heading', 'Đơn hàng')
@section('content')
@php
    $tabs = ['' => 'Tất cả', 'pending' => 'Chờ xác nhận', 'awaiting_payment' => 'Chờ thanh toán', 'paid' => 'Đã thanh toán', 'processing' => 'Đang chuẩn bị', 'shipping' => 'Đang giao', 'completed' => 'Hoàn thành', 'cancelled' => 'Đã hủy'];
@endphp
<div class="tabs">
  @foreach ($tabs as $v => $label)
  <a href="{{ route('admin.orders', array_filter(['trang_thai' => $v ?: null, 'ma' => $code ?: null])) }}" class="{{ $status === $v ? 'active' : '' }}">{{ $label }}</a>
  @endforeach
</div>
<div class="toolbar">
  <form method="get" class="filters-inline">
    @if ($status !== '')<input type="hidden" name="trang_thai" value="{{ $status }}">@endif
    <div class="input-icon"><x-icon name="search" /><input class="input" type="search" name="ma" value="{{ $code }}" placeholder="Tìm theo mã đơn" maxlength="20"></div>
    <button class="btn btn-outline" type="submit">Tìm</button>
  </form>
</div>
<section class="panel flush">
  <div class="table-wrap"><table class="table">
    <thead><tr><th>Mã đơn</th><th>Thời gian</th><th>Người nhận</th><th>Thanh toán</th><th class="r">Tổng tiền</th><th>Trạng thái</th></tr></thead>
    <tbody>
    @forelse ($orders as $o)<tr>
      <td><a href="{{ route('admin.order_detail', ['code' => $o->order_code]) }}"><b>{{ $o->order_code }}</b></a></td>
      <td class="nowrap">{{ $o->created_at->format('H:i d/m/Y') }}</td>
      <td>{{ $o->recipient_name }}@if ($o->isGuest()) <span class="badge badge-muted">Vãng lai</span>@endif</td>
      <td><span class="small">{{ $o->paymentMethodLabel() }}</span><br>@include('admin._partials.pay_badge', ['order' => $o])</td>
      <td class="r nowrap"><b>{{ money($o->total) }}</b></td>
      <td>@include('admin._partials.status_badge', ['order' => $o])</td>
    </tr>
    @empty
    <tr><td colspan="6" class="muted center">Không có đơn hàng.</td></tr>
    @endforelse
    </tbody>
  </table></div>
</section>
@endsection
