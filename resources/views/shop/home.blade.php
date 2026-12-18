@extends('layouts.base')
@section('title', 'Laptop, máy tính, linh kiện chính hãng')
@section('content')
@php($hero = $featured->firstWhere('category_id', $categories->first()?->id) ?? $featured->first())
<div class="container">
  <section class="hero">
    <aside class="hero-cats">
      @foreach ($categories as $c)
        <a href="{{ route('shop.category', ['slug' => $c->slug]) }}"><x-icon :name="$c->icon" /><span>{{ $c->name }}</span><x-icon name="chevron-right" class="chev" /></a>
      @endforeach
    </aside>
    <div class="hero-main">
      <div class="hero-text">
        <span class="eyebrow">Ưu đãi tháng này</span>
        <h1>Nâng cấp góc làm việc với thiết bị chính hãng</h1>
        <p>Laptop, máy tính và phụ kiện từ Apple, ASUS, Dell, Lenovo, Logitech... Giá tốt, giao nhanh, bảo hành tận nơi.</p>
        <div class="hero-actions">
          <a class="btn btn-primary btn-lg" href="{{ route('shop.category', ['slug' => 'laptop']) }}">Mua laptop ngay <x-icon name="arrow-right" /></a>
          <a class="btn btn-ghost-light btn-lg" href="{{ route('shop.search') }}">Xem tất cả sản phẩm</a>
        </div>
      </div>
      @if ($hero)<a class="hero-img" href="{{ route('shop.product', ['slug' => $hero->slug]) }}"><x-shop.product-img :p="$hero" /></a>@endif
    </div>
    <div class="hero-side">
      @php($sideItems = $hero ? $featured->where('category_id', '!=', $hero->category_id)->values()->take(2) : $featured->take(2))
      @foreach ($sideItems as $p)
      <a class="promo" href="{{ route('shop.product', ['slug' => $p->slug]) }}">
        <div><span class="eyebrow">{{ $p->brand }}</span><b>{{ explode('(', $p->name)[0] }}</b><span class="promo-price">{{ money($p->price) }}</span></div>
        <x-shop.product-img :p="$p" />
      </a>
      @endforeach
    </div>
  </section>

  @if ($deals->isNotEmpty())
  <section class="block deals">
    <div class="block-head">
      <h2><x-icon name="zap" /> Giá sốc hôm nay</h2>
      <a href="{{ route('shop.search', ['sort' => 'price_desc']) }}">Xem tất cả <x-icon name="chevron-right" /></a>
    </div>
    <div class="rail">@foreach ($deals as $p)<x-shop.product-card :p="$p" />@endforeach</div>
  </section>
  @endif

  <section class="block">
    <div class="block-head"><h2>Danh mục nổi bật</h2></div>
    <div class="cat-grid">
      @foreach ($categories as $c)
        <a href="{{ route('shop.category', ['slug' => $c->slug]) }}" class="cat-tile"><x-icon :name="$c->icon" /><span>{{ $c->name }}</span></a>
      @endforeach
    </div>
  </section>

  @foreach ($sections as $section)
  @php($c = $section['category'])
  <section class="block">
    <div class="block-head">
      <h2>{{ $c->name }}</h2>
      <a href="{{ route('shop.category', ['slug' => $c->slug]) }}">Xem tất cả <x-icon name="chevron-right" /></a>
    </div>
    <div class="rail">@foreach ($section['rows'] as $p)<x-shop.product-card :p="$p" />@endforeach</div>
  </section>
  @endforeach

  @if (!empty($brands))
  <section class="block">
    <div class="block-head"><h2>Thương hiệu</h2></div>
    <div class="brand-row">@foreach ($brands as $b)<a href="{{ route('shop.search', ['q' => $b]) }}">{{ $b }}</a>@endforeach</div>
  </section>
  @endif
</div>
@endsection
