@extends('layouts.admin')
@section('title', 'Sản phẩm')
@section('heading', 'Sản phẩm')
@section('content')
<div class="toolbar">
  <form method="get" class="filters-inline">
    <div class="input-icon"><x-icon name="search" /><input class="input" type="search" name="q" value="{{ $term }}" placeholder="Tên, SKU, thương hiệu" maxlength="100"></div>
    <select class="input" name="danh_muc">
      <option value="">Tất cả danh mục</option>
      @foreach ($categories as $c)<option value="{{ $c->id }}" @selected($catId === $c->id)>{{ $c->name }}</option>@endforeach
    </select>
    <select class="input" name="trang_thai">
      <option value="">Mọi trạng thái</option>
      <option value="sap-het" @selected($state === 'sap-het')>Sắp hết hàng (≤ 5)</option>
      <option value="an" @selected($state === 'an')>Đang ẩn</option>
    </select>
    <button class="btn btn-outline" type="submit"><x-icon name="funnel" /> Lọc</button>
  </form>
  <a class="btn btn-primary" href="{{ route('admin.product_new') }}"><x-icon name="plus" /> Thêm sản phẩm</a>
</div>
<section class="panel flush">
  <div class="table-wrap"><table class="table">
    <thead><tr><th>Sản phẩm</th><th>Danh mục</th><th class="r">Giá bán</th><th class="c">Tồn kho</th><th>Trạng thái</th><th class="r">Thao tác</th></tr></thead>
    <tbody>
    @forelse ($products as $p)
    <tr class="{{ $p->is_active ? '' : 'row-muted' }}">
      <td class="prod">
        @if ($p->cover())<img src="{{ asset('uploads/'.$p->cover()) }}" alt="" loading="lazy">@else<span class="thumb-ph"><x-icon name="image" /></span>@endif
        <span><a href="{{ route('admin.product_edit', ['pid' => $p->id]) }}"><b>{{ $p->name }}</b></a><small class="muted">{{ $p->sku }} · {{ $p->brand }} · {{ $p->images->count() }} ảnh</small></span>
      </td>
      <td>{{ $p->category?->name }}</td>
      <td class="r nowrap">{{ money($p->price) }}@if ($p->old_price && $p->old_price > $p->price)<br><del class="muted small">{{ money($p->old_price) }}</del>@endif</td>
      <td class="c"><span class="badge {{ $p->stock === 0 ? 'badge-danger' : ($p->stock <= 5 ? 'badge-warn' : 'badge-ok') }}">{{ $p->stock }}</span></td>
      <td>@if ($p->is_active)<span class="badge badge-ok">Đang bán</span>@else<span class="badge badge-muted">Đang ẩn</span>@endif @if ($p->is_featured) <span class="badge badge-info">Nổi bật</span>@endif</td>
      <td class="r nowrap">
        <a class="icon-btn ghost" href="{{ route('admin.product_edit', ['pid' => $p->id]) }}" title="Sửa"><x-icon name="square-pen" /></a>
        <a class="icon-btn ghost" href="{{ route('shop.product', ['slug' => $p->slug]) }}" target="_blank" rel="noopener" title="Xem trên cửa hàng"><x-icon name="external-link" /></a>
        <form method="post" action="{{ route('admin.product_toggle', ['pid' => $p->id]) }}" class="inline">
          @csrf
          <button class="icon-btn ghost" type="submit" title="{{ $p->is_active ? 'Ẩn sản phẩm' : 'Hiển thị sản phẩm' }}"><x-icon name="{{ $p->is_active ? 'eye-off' : 'eye' }}" /></button>
        </form>
      </td>
    </tr>
    @empty
    <tr><td colspan="6" class="muted center">Không tìm thấy sản phẩm phù hợp.</td></tr>
    @endforelse
    </tbody>
  </table></div>
</section>
<p class="muted small">Hiển thị {{ $products->count() }} sản phẩm.</p>
@endsection
