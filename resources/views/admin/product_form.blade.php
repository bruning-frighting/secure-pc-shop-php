@extends('layouts.admin')
@php
    $isEdit = $product !== null;
    $val = fn (string $k, $default = '') => old($k, $product?->{$k} ?? $default);
    $active = session()->hasOldInput() ? (bool) old('is_active') : ($product ? (bool) $product->is_active : true);
    $featured = session()->hasOldInput() ? (bool) old('is_featured') : ($product ? (bool) $product->is_featured : false);
    $categoryOptions = ['' => 'Chọn danh mục'] + $categories->pluck('name', 'id')->all();
    $images = $isEdit ? $product->images : collect();
    $cover = $isEdit ? $product->cover() : null;
    $maxImages = \App\Support\ImageUploader::MAX_IMAGES;
@endphp
@section('title', $isEdit ? $product->name : 'Thêm sản phẩm')
@section('heading', $isEdit ? 'Sửa sản phẩm' : 'Thêm sản phẩm')
@section('content')
<p><a class="link" href="{{ route('admin.products') }}"><x-icon name="arrow-left" /> Danh sách sản phẩm</a></p>
<form method="post" enctype="multipart/form-data" novalidate id="product-form" class="adm-form"
      action="{{ $isEdit ? route('admin.product_update', ['pid' => $product->id]) : route('admin.product_store') }}">
  @csrf
  <div class="adm-form-main">
    <section class="panel">
      <h2 class="panel-title">Thông tin chung</h2>
      @include('admin._partials.field', ['name' => 'name', 'label' => 'Tên sản phẩm', 'value' => $val('name'), 'placeholder' => 'Ví dụ: Laptop ASUS Vivobook 15 OLED'])
      <div class="grid-3">
        @include('admin._partials.field', ['name' => 'sku', 'label' => 'SKU', 'value' => $val('sku'), 'placeholder' => 'ASUS-VB15-01'])
        @include('admin._partials.field', ['name' => 'brand', 'label' => 'Thương hiệu', 'value' => $val('brand'), 'placeholder' => 'ASUS'])
        @include('admin._partials.select', ['name' => 'category_id', 'label' => 'Danh mục', 'options' => $categoryOptions, 'selected' => $val('category_id')])
      </div>
      @include('admin._partials.field', ['name' => 'short_desc', 'label' => 'Mô tả ngắn', 'value' => $val('short_desc'), 'placeholder' => 'Một câu giới thiệu ngắn hiển thị dưới tên sản phẩm'])
      @include('admin._partials.field', ['name' => 'highlights', 'label' => 'Điểm nổi bật', 'value' => $val('highlights'), 'placeholder' => 'Core i5 13420H|16GB RAM|512GB SSD', 'help' => 'Tối đa 4 thông số, hiển thị trên thẻ sản phẩm.'])
      @include('admin._partials.field', ['name' => 'description', 'label' => 'Mô tả chi tiết', 'value' => $val('description'), 'multiline' => true, 'rows' => 6])
      @include('admin._partials.field', ['name' => 'specs', 'label' => 'Thông số kỹ thuật', 'value' => $val('specs'), 'multiline' => true, 'rows' => 8, 'cls' => 'input mono', 'placeholder' => "CPU: Intel Core i5-13420H\nRAM: 16GB DDR4"])
    </section>
    <section class="panel">
      <h2 class="panel-title">Hình ảnh <span class="muted small">({{ $images->count() }}/{{ $maxImages }})</span></h2>
      @if ($images->isNotEmpty())
      <div class="img-grid">
        @foreach ($images as $im)
        <figure class="{{ $im->filename === $cover ? 'is-cover' : '' }}">
          <img src="{{ asset('uploads/'.$im->filename) }}" alt="{{ $im->alt }}">
          @if ($im->filename === $cover)<span class="badge badge-info">Ảnh đại diện</span>@endif
          <figcaption>
            @if ($im->filename !== $cover)<button class="btn btn-sm btn-outline" type="submit" form="img-cover-{{ $im->id }}">Đặt làm đại diện</button>@endif
            <button class="icon-btn ghost danger" type="submit" form="img-del-{{ $im->id }}" title="Gỡ ảnh" data-confirm="Gỡ ảnh này khỏi sản phẩm?"><x-icon name="trash-2" /></button>
          </figcaption>
        </figure>
        @endforeach
      </div>
      @endif
      <label class="dropzone">
        <x-icon name="upload" />
        <span><b>Chọn ảnh để tải lên</b><small>JPG, PNG hoặc WEBP, tối đa 2 MB mỗi ảnh. Ảnh được nén lại và xóa thông tin EXIF.</small></span>
        <input type="file" name="images[]" accept="image/jpeg,image/png,image/webp" multiple>
      </label>
      @error('images')<p class="error">{{ $message }}</p>@enderror
      @error('images.*')<p class="error">{{ $message }}</p>@enderror
    </section>
  </div>
  <aside class="adm-form-side">
    <section class="panel">
      <h2 class="panel-title">Giá và tồn kho</h2>
      @include('admin._partials.field', ['name' => 'price', 'label' => 'Giá bán (VNĐ)', 'value' => $val('price'), 'inputmode' => 'numeric'])
      @include('admin._partials.field', ['name' => 'old_price', 'label' => 'Giá gốc (VNĐ)', 'value' => $val('old_price'), 'inputmode' => 'numeric', 'help' => 'Để trống nếu không giảm giá.'])
      <div class="grid-2">
        @include('admin._partials.field', ['name' => 'stock', 'label' => 'Tồn kho', 'value' => $val('stock'), 'inputmode' => 'numeric'])
        @include('admin._partials.field', ['name' => 'warranty_months', 'label' => 'Bảo hành (tháng)', 'value' => $val('warranty_months'), 'inputmode' => 'numeric'])
      </div>
    </section>
    <section class="panel">
      <h2 class="panel-title">Hiển thị</h2>
      <label class="switch"><input type="checkbox" name="is_active" value="1" @checked($active)><span></span>Đang bán</label>
      <label class="switch"><input type="checkbox" name="is_featured" value="1" @checked($featured)><span></span>Nổi bật</label>
      @if ($isEdit)<p class="mt"><a class="link" href="{{ route('shop.product', ['slug' => $product->slug]) }}" target="_blank" rel="noopener"><x-icon name="external-link" /> Xem trên cửa hàng</a></p>@endif
    </section>
    <button class="btn btn-primary btn-block btn-lg" type="submit"><x-icon name="check" /> Lưu sản phẩm</button>
  </aside>
</form>
@foreach ($images as $im)
<form method="post" action="{{ route('admin.product_image', ['pid' => $product->id, 'iid' => $im->id, 'action' => 'dai-dien']) }}" id="img-cover-{{ $im->id }}" hidden>@csrf</form>
<form method="post" action="{{ route('admin.product_image', ['pid' => $product->id, 'iid' => $im->id, 'action' => 'xoa']) }}" id="img-del-{{ $im->id }}" hidden>@csrf</form>
@endforeach
@endsection
