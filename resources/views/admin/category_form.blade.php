@extends('layouts.admin')
@section('title', 'Sửa danh mục')
@section('heading', 'Sửa danh mục')
@section('content')
<p><a class="link" href="{{ route('admin.categories') }}"><x-icon name="arrow-left" /> Danh mục</a></p>
<form method="post" action="{{ route('admin.category_update', ['cid' => $category->id]) }}" novalidate class="panel narrow-form">
  @csrf
  @include('admin._partials.field', ['name' => 'name', 'label' => 'Tên danh mục', 'value' => old('name', $category->name)])
  @include('admin._partials.select', ['name' => 'icon', 'label' => 'Biểu tượng', 'options' => array_combine(\App\Http\Requests\CategoryRequest::ICONS, \App\Http\Requests\CategoryRequest::ICONS), 'selected' => old('icon', $category->icon)])
  @include('admin._partials.field', ['name' => 'sort_order', 'label' => 'Thứ tự hiển thị', 'value' => old('sort_order', $category->sort_order), 'inputmode' => 'numeric'])
  <label class="switch"><input type="checkbox" name="is_active" value="1" @checked(session()->hasOldInput() ? (bool) old('is_active') : $category->is_active)><span></span>Hiển thị</label>
  <div class="actions mt"><button class="btn btn-primary" type="submit"><x-icon name="check" /> Lưu</button><a class="btn btn-outline" href="{{ route('admin.categories') }}">Hủy</a></div>
</form>
@endsection
