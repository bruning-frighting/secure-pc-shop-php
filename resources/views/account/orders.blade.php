@extends('account._layout')
@section('title', 'Đơn hàng của tôi')
@section('account')
<div class="panel">
  <h1>Đơn hàng của tôi</h1>
  @forelse ($orders as $o)
  <a class="order-row" href="{{ route('account.order_detail', ['code' => $o->order_code]) }}">
    <div class="order-thumbs">@foreach ($o->items->take(3) as $it)@if ($it->product?->cover)<img src="{{ asset('uploads/' . $it->product->cover) }}" alt="">@endif @endforeach</div>
    <div class="order-info"><b>{{ $o->order_code }}</b><span>{{ $o->created_at?->format('d/m/Y H:i') }} · {{ $o->items->count() }} sản phẩm · {{ $o->paymentMethodLabel() }}</span></div>
    <div class="order-total"><b>{{ number_format($o->total, 0, ',', '.') }} đ</b><span class="badge badge-muted">{{ $o->statusLabel() }}</span></div>
  </a>
  @empty
  <div class="empty"><x-icon name="receipt"/><p>Bạn chưa có đơn hàng nào.</p><a class="btn btn-primary" href="{{ route('shop.home') }}">Mua sắm ngay</a></div>
  @endforelse
</div>
@endsection
