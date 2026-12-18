@extends('shop._page')
@section('title', 'Nguồn hình ảnh')
@section('doc')
<h1>Nguồn hình ảnh sản phẩm</h1>
<p>Ảnh sản phẩm trên website là ảnh chụp thực tế từ Wikimedia Commons, được sử dụng theo giấy phép Creative Commons hoặc thuộc phạm vi công cộng. Chúng tôi xin cảm ơn các tác giả.</p>
<table class="table">
  <thead><tr><th>Sản phẩm</th><th>Tác giả</th><th>Giấy phép</th><th>Nguồn</th></tr></thead>
  <tbody>
  @foreach ($rows as $img)
    @php($p = $img->product)
    @php($c = explode(' | ', (string) $img->credit))
    <tr>
      <td><a href="{{ route('shop.product', ['slug' => $p->slug]) }}">{{ $p->name }}</a></td>
      <td>{{ $c[0] }}</td>
      <td>{{ $c[1] ?? '' }}</td>
      <td>@if (isset($c[2]) && str_starts_with($c[2], 'https://commons.wikimedia.org/'))<a href="{{ $c[2] }}" rel="noopener noreferrer nofollow" target="_blank">Wikimedia Commons</a>@endif</td>
    </tr>
  @endforeach
  </tbody>
</table>
@endsection
