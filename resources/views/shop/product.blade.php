@extends('layouts.base')
@section('title', $p->name)
@section('content')
@php($user = auth()->user())
<div class="container">
  <nav class="breadcrumb"><a href="{{ route('shop.home') }}">Trang chủ</a><x-icon name="chevron-right" /><a href="{{ route('shop.category', ['slug' => $p->category->slug]) }}">{{ $p->category->name }}</a><x-icon name="chevron-right" /><span>{{ $p->name }}</span></nav>
  <div class="pd">
    <div class="pd-gallery" data-gallery>
      <div class="pd-main">
        @if ($cover = $p->cover())
        <img src="{{ asset('uploads/'.$cover) }}" alt="{{ $p->name }}" data-main>
        @else
        <span class="img-placeholder big"><x-icon :name="$p->category->icon" /></span>
        @endif
        @if ($p->discountPercent())<span class="tag-sale">-{{ $p->discountPercent() }}%</span>@endif
      </div>
      @if ($p->images->count() > 1)
      <div class="pd-thumbs">
        @foreach ($p->images as $im)
          <button type="button" class="{{ $im->filename === $cover ? 'active' : '' }}" data-src="{{ asset('uploads/'.$im->filename) }}" aria-label="Ảnh {{ $loop->iteration }}">
            <img src="{{ asset('uploads/'.$im->filename) }}" alt="" loading="lazy">
          </button>
        @endforeach
      </div>
      @endif
    </div>

    <div class="pd-info">
      <div class="pd-meta"><span class="pcard-brand">{{ $p->brand }}</span><span>Mã: {{ $p->sku }}</span>@if ($avg)<span class="stars"><x-icon name="star" /> {{ $avg }}/5 ({{ count($reviews) }})</span>@endif</div>
      <h1>{{ $p->name }}</h1>
      @if ($p->highlightList())<ul class="chips big">@foreach ($p->highlightList() as $h)<li>{{ $h }}</li>@endforeach</ul>@endif
      <div class="price-box">
        <strong>{{ money($p->price) }}</strong>
        @if ($p->old_price && $p->old_price > $p->price)<del>{{ money($p->old_price) }}</del><span class="tag-sale inline">-{{ $p->discountPercent() }}%</span>@endif
        <p>Giá đã bao gồm VAT @if ($p->price >= (int) config('payments.shipping.free_from')) · Miễn phí giao hàng @endif</p>
      </div>
      <p class="pd-short">{{ $p->short_desc }}</p>
      <p class="stock {{ $p->stock > 0 ? 'in' : 'out' }}"><x-icon :name="$p->stock > 0 ? 'package-check' : 'ban'" /> {{ $p->stock > 5 ? 'Còn hàng' : ($p->stock > 0 ? 'Chỉ còn '.$p->stock.' sản phẩm' : 'Tạm hết hàng') }}</p>
      @if ($user && $user->is_admin)
        <div class="alert alert-info"><x-icon name="info" /><span>Bạn đang đăng nhập bằng tài khoản quản trị.@if (\Illuminate\Support\Facades\Route::has('admin.product_edit')) <a href="{{ route('admin.product_edit', ['pid' => $p->id]) }}">Chỉnh sửa sản phẩm này</a>@endif</span></div>
      @elseif ($p->stock > 0)
      <form method="post" action="{{ route('cart.add') }}" class="buy-form">
        @csrf
        <input type="hidden" name="product_id" value="{{ $p->id }}">
        <div class="qty-box" data-qty>
          <button type="button" data-step="-1" aria-label="Giảm"><x-icon name="minus" /></button>
          <input type="number" name="qty" value="1" min="1" max="{{ min(10, $p->stock) }}" aria-label="Số lượng">
          <button type="button" data-step="1" aria-label="Tăng"><x-icon name="plus" /></button>
        </div>
        <button class="btn btn-primary btn-lg grow" type="submit" name="buy_now" value="1"><b>Mua ngay</b></button>
        <button class="btn btn-outline btn-lg" type="submit"><x-icon name="shopping-cart" /> Thêm vào giỏ</button>
      </form>
      @endif
      <ul class="policies">
        <li><x-icon name="shield-check" /> Bảo hành chính hãng {{ $p->warranty_months }} tháng</li>
        <li><x-icon name="rotate-ccw" /> Đổi mới trong 7 ngày nếu có lỗi từ nhà sản xuất</li>
        <li><x-icon name="truck" /> Giao hàng toàn quốc, kiểm tra hàng trước khi nhận</li>
        <li><x-icon name="headset" /> Tư vấn miễn phí, hỗ trợ cài đặt và kỹ thuật</li>
      </ul>
    </div>
  </div>

  <div class="pd-tabs">
    <section class="panel">
      <h2>Thông số kỹ thuật</h2>
      <table class="table specs">@foreach ($p->specRows() as $k => $v)<tr><th>{{ $k }}</th><td>{{ $v }}</td></tr>@endforeach</table>
    </section>
    <section class="panel">
      <h2>Mô tả sản phẩm</h2>
      <div class="prewrap">{{ $p->description }}</div>
    </section>
  </div>

  <section class="panel">
    <h2>Đánh giá sản phẩm</h2>
    @if ($user && !$user->is_admin)
    <form method="post" action="{{ route('shop.review', ['slug' => $p->slug]) }}" class="review-form">
      @csrf
      <div class="grid-2">
        <div class="field{{ $errors->has('rating') ? ' has-error' : '' }}">
          <label class="label" for="rating">Đánh giá</label>
          <select class="input" id="rating" name="rating">
            @foreach ([5 => '5 sao', 4 => '4 sao', 3 => '3 sao', 2 => '2 sao', 1 => '1 sao'] as $val => $lbl)
              <option value="{{ $val }}" {{ (int) old('rating', 5) === $val ? 'selected' : '' }}>{{ $lbl }}</option>
            @endforeach
          </select>
          @foreach ($errors->get('rating') as $message)<p class="error">{{ $message }}</p>@endforeach
        </div>
      </div>
      <div class="field{{ $errors->has('content') ? ' has-error' : '' }}">
        <label class="label" for="content">Nhận xét</label>
        <textarea class="input" id="content" name="content" rows="4" placeholder="Chia sẻ cảm nhận của bạn về sản phẩm">{{ old('content') }}</textarea>
        @foreach ($errors->get('content') as $message)<p class="error">{{ $message }}</p>@endforeach
      </div>
      <button class="btn btn-primary" type="submit">Gửi đánh giá</button>
    </form>
    @elseif (!$user)
    <p class="muted"><a href="{{ route('auth.login', ['next' => request()->path()]) }}">Đăng nhập</a> để đánh giá sản phẩm bạn đã mua.</p>
    @endif
    @forelse ($reviews as $r)
      <div class="review"><b>{{ $r->user->full_name }}</b> <span class="stars">{{ str_repeat('★', $r->rating) }}{{ str_repeat('☆', 5 - $r->rating) }}</span>
        <span class="muted">{{ $r->created_at->format('d/m/Y') }}</span>
        <p class="prewrap">{{ $r->content }}</p></div>
    @empty
      <p class="muted">Chưa có đánh giá nào cho sản phẩm này.</p>
    @endforelse
  </section>

  @if (!empty($related) && count($related) > 0)
  <section class="block">
    <div class="block-head"><h2>Sản phẩm tương tự</h2></div>
    <div class="rail">@foreach ($related as $x)<x-shop.product-card :p="$x" />@endforeach</div>
  </section>
  @endif
</div>
@endsection
