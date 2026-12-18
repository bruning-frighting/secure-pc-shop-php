@extends('layouts.admin')
@section('title', 'Danh mục')
@section('heading', 'Danh mục sản phẩm')
@section('content')
<div class="adm-form">
  <section class="panel flush adm-form-main">
    <div class="table-wrap"><table class="table">
      <thead><tr><th>Danh mục</th><th>Đường dẫn</th><th class="c">Thứ tự</th><th class="c">Sản phẩm</th><th>Trạng thái</th><th></th></tr></thead>
      <tbody>@forelse ($categories as $c)<tr class="{{ $c->is_active ? '' : 'row-muted' }}">
        <td><span class="cat-ic"><x-icon name="{{ $c->icon }}" /></span> <b>{{ $c->name }}</b></td>
        <td class="muted">/danh-muc/{{ $c->slug }}</td>
        <td class="c">{{ $c->sort_order }}</td>
        <td class="c"><a href="{{ route('admin.products', ['danh_muc' => $c->id]) }}">{{ $c->products_count }}</a></td>
        <td>@if ($c->is_active)<span class="badge badge-ok">Hiển thị</span>@else<span class="badge badge-muted">Ẩn</span>@endif</td>
        <td class="r"><a class="icon-btn ghost" href="{{ route('admin.category_edit', ['cid' => $c->id]) }}" title="Sửa"><x-icon name="square-pen" /></a></td>
      </tr>@empty
      <tr><td colspan="6" class="muted center">Chưa có danh mục.</td></tr>
      @endforelse</tbody>
    </table></div>
  </section>
  <aside class="adm-form-side">
    <form method="post" action="{{ route('admin.category_store') }}" novalidate class="panel">
      @csrf
      <h2 class="panel-title">Thêm danh mục</h2>
      @include('admin._partials.field', ['name' => 'name', 'label' => 'Tên danh mục', 'value' => old('name'), 'placeholder' => 'Ví dụ: Máy in'])
      @include('admin._partials.select', ['name' => 'icon', 'label' => 'Biểu tượng', 'options' => array_combine(\App\Http\Requests\CategoryRequest::ICONS, \App\Http\Requests\CategoryRequest::ICONS), 'selected' => old('icon')])
      @include('admin._partials.field', ['name' => 'sort_order', 'label' => 'Thứ tự hiển thị', 'value' => old('sort_order', 0), 'inputmode' => 'numeric'])
      <label class="switch"><input type="checkbox" name="is_active" value="1" @checked(old('is_active', true))><span></span>Hiển thị</label>
      <button class="btn btn-primary btn-block mt" type="submit"><x-icon name="plus" /> Thêm danh mục</button>
    </form>
  </aside>
</div>
@endsection
