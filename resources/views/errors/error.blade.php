@extends('layouts.base')
@section('title', $title)
@section('content')
<div class="container">
  <div class="empty-state">
    <div class="err-code">{{ $code }}</div>
    <h1>{{ $title }}</h1>
    <p class="muted">{{ $message }}</p>
    <div class="actions center">
      <a class="btn btn-primary" href="{{ route('shop.home') }}"><x-icon name="house" /> Về trang chủ</a>
      @if ($code === 404)<a class="btn btn-outline" href="{{ route('shop.search') }}"><x-icon name="search" /> Tìm sản phẩm</a>@endif
    </div>
  </div>
</div>
@endsection
