@extends('account._layout')
@section('title', 'Đơn hàng ' . $order->order_code)
@section('account')
<div class="panel">
  <p><a href="{{ route('account.orders') }}"><x-icon name="arrow-left"/> Danh sách đơn hàng</a></p>
  @include('checkout._order', ['order' => $order])
  @if ($order->payment_method === 'bank' && $order->payment_status !== 'paid' && $order->status !== 'cancelled')
    <a class="btn btn-outline" href="{{ route('checkout.done', ['code' => $order->order_code]) }}"><x-icon name="qr-code"/> Xem mã QR chuyển khoản</a>
  @endif
</div>
@endsection
