<!doctype html>
<html lang="vi">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title>Thanh toán đơn hàng | Cổng thanh toán</title>
<link rel="stylesheet" href="{{ asset('css/fonts.css') }}">
<link rel="stylesheet" href="{{ asset('css/style.css') }}"></head>
<body class="gateway">
<div class="gw">
  <header class="gw-head">
    <div class="gw-brand"><x-icon name="shield-check" /><span>Cổng thanh toán {{ $provider }}</span></div>
    <span class="gw-env">Môi trường thử nghiệm</span>
  </header>
  @if (! $valid)
  <div class="gw-body">
    <div class="alert alert-danger"><x-icon name="circle-x" /><span>Yêu cầu thanh toán không hợp lệ. Giao dịch đã bị từ chối.</span></div>
    <a class="btn btn-outline btn-block" href="{{ route('shop.home') }}">Quay lại cửa hàng</a>
  </div>
  @else
  <div class="gw-body">
    <div class="gw-amount">
      <span>Số tiền thanh toán</span>
      <strong>{{ money($amount) }}</strong>
    </div>
    <dl class="kv">
      <dt>Nhà cung cấp</dt><dd>{{ config('shop.name') }}</dd>
      <dt>Phương thức</dt><dd>{{ $method }}</dd>
      <dt>Mã giao dịch</dt><dd>{{ $ref }}</dd>
      <dt>Nội dung</dt><dd>{{ $info }}</dd>
    </dl>
    <form method="post" action="{{ $action }}" class="gw-actions">
      @csrf
      @foreach ($params as $k => $v)<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endforeach
      <button class="btn btn-primary btn-block btn-lg" name="outcome" value="success" type="submit"><x-icon name="lock" /> Xác nhận thanh toán</button>
      <button class="btn btn-outline btn-block" name="outcome" value="cancel" type="submit">Hủy giao dịch</button>
    </form>
  </div>
  @endif
  <footer class="gw-foot"><x-icon name="lock" /> Kết nối được mã hóa an toàn</footer>
</div>
</body></html>
