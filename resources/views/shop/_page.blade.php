@extends('layouts.base')
@section('content')
<div class="container">
  <nav class="breadcrumb"><a href="{{ route('shop.home') }}">Trang chủ</a><x-icon name="chevron-right" /><span>@yield('title')</span></nav>
  <article class="panel doc">@yield('doc')</article>
</div>
@endsection
