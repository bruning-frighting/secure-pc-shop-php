@extends('layouts.base')
@section('title', $title)
@section('content')
@php($sorts = ['new' => 'Mới nhất', 'price_asc' => 'Giá thấp - cao', 'price_desc' => 'Giá cao - thấp', 'name' => 'Tên A - Z'])
<div class="container">
  <nav class="breadcrumb"><a href="{{ route('shop.home') }}">Trang chủ</a><x-icon name="chevron-right" /><span>{{ $title }}</span></nav>
  <div class="list-head">
    <h1 class="page-title">{{ $title }} <small>{{ $pagination->total() }} sản phẩm</small></h1>
    <div class="sort-chips">
      @foreach ($sorts as $key => $label)
        <a href="{{ $listUrl(['sort' => $key, 'page' => 1]) }}" class="{{ $sort === $key ? 'active' : '' }}">{{ $label }}</a>
      @endforeach
    </div>
  </div>
  <div class="listing">
    <aside class="filters">
      <form method="get">
        @if (request('q'))<input type="hidden" name="q" value="{{ request('q') }}">@endif
        <input type="hidden" name="sort" value="{{ $sort }}">
        <h3><x-icon name="funnel" /> Bộ lọc</h3>
        <div class="filter-group">
          <p class="label">Thương hiệu</p>
          <label class="radio"><input type="radio" name="brand" value="" {{ $brand ? '' : 'checked' }}> Tất cả</label>
          @foreach ($brands as $b)
          <label class="radio"><input type="radio" name="brand" value="{{ $b }}" {{ $b === $brand ? 'checked' : '' }}> {{ $b }}</label>
          @endforeach
        </div>
        <div class="filter-group">
          <p class="label">Khoảng giá</p>
          <div class="price-inputs">
            <input class="input" type="number" name="min" min="0" step="500000" placeholder="Từ" value="{{ $minPrice ?? '' }}">
            <input class="input" type="number" name="max" min="0" step="500000" placeholder="Đến" value="{{ $maxPrice ?? '' }}">
          </div>
        </div>
        <button class="btn btn-primary btn-block" type="submit">Áp dụng</button>
      </form>
    </aside>
    <div>
      @if (count($products) > 0)
        <div class="grid">@foreach ($products as $p)<x-shop.product-card :p="$p" />@endforeach</div>
        @if ($pagination->lastPage() > 1)
        <nav class="pager">
          @foreach ($pageNumbers as $n)
            @if ($n)<a class="{{ $n === $pagination->currentPage() ? 'active' : '' }}" href="{{ $listUrl(['page' => $n]) }}">{{ $n }}</a>@else<span>…</span>@endif
          @endforeach
        </nav>
        @endif
      @else
        <div class="empty"><x-icon name="package-search" /><p>Không tìm thấy sản phẩm phù hợp.</p><a class="btn btn-outline" href="{{ route('shop.home') }}">Về trang chủ</a></div>
      @endif
    </div>
  </div>
</div>
@endsection
