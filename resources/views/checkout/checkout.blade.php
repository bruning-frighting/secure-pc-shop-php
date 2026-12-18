@extends('layouts.base')
@section('title', 'Đặt hàng')
@section('content')
@php($payOptions = [
    'cod' => ['Thanh toán khi nhận hàng', 'banknote', 'Thanh toán bằng tiền mặt khi nhận hàng.'],
    'bank' => ['Chuyển khoản ngân hàng qua mã QR', 'qr-code', 'Quét mã QR bằng ứng dụng ngân hàng, tự điền số tiền và nội dung.'],
    'vnpay' => ['Thẻ ATM / Visa / Mastercard qua VNPay', 'credit-card', 'Thẻ ATM nội địa, Visa, Mastercard, JCB.'],
    'momo' => ['Ví MoMo', 'wallet', 'Thanh toán nhanh qua ví điện tử MoMo.'],
])
@php($payOptions = array_intersect_key($payOptions, array_flip(\App\Http\Requests\CheckoutRequest::allowedMethods())))
<div class="container">
  <ol class="steps">
    <li class="done"><span>1</span>Giỏ hàng</li>
    <li class="active"><span>2</span>Thông tin đặt hàng</li>
    <li><span>3</span>Hoàn tất</li>
  </ol>
  <form method="post" action="{{ route('checkout.checkout') }}" novalidate class="checkout-layout">
    @csrf
    <div class="checkout-main">
      @guest
      <div class="panel guest-hint">
        <x-icon name="circle-user" />
        <p>Đã có tài khoản? <a href="{{ route('auth.login', ['next' => route('checkout.checkout')]) }}">Đăng nhập</a> để điền sẵn thông tin và theo dõi đơn hàng. Bạn vẫn có thể đặt hàng không cần tài khoản.</p>
      </div>
      @endguest
      <section class="panel">
        <h2 class="panel-title"><x-icon name="user" /> Thông tin người nhận</h2>
        <div class="grid-2">
          <x-shop.field name="recipient_name" label="Họ và tên người nhận" placeholder="Nguyễn Văn A" autocomplete="name" :value="$prefill['recipient_name'] ?? null" />
          <x-shop.field name="phone" label="Số điện thoại" placeholder="09xx xxx xxx" autocomplete="tel" inputmode="tel" :value="$prefill['phone'] ?? null" />
        </div>
        <x-shop.field name="email" label="Email nhận thông tin đơn hàng" placeholder="email@cua-ban.com" autocomplete="email" inputmode="email" help="Chúng tôi gửi xác nhận đơn hàng và mã tra cứu đơn qua email này." :value="$prefill['email'] ?? null" />
      </section>
      <section class="panel">
        <h2 class="panel-title"><x-icon name="map-pin" /> Địa chỉ nhận hàng</h2>
        <div class="grid-2" data-address data-src="{{ asset('data/vn-address.json') }}">
          <div class="field{{ $errors->has('province') ? ' has-error' : '' }}">
            <label class="label" for="province">Tỉnh / Thành phố</label>
            <select class="input" id="province" name="province" data-province="1">
              @foreach ($provinces as $code => $name)
                <option value="{{ $code }}" {{ (string) old('province', $prefill['province'] ?? '') === (string) $code ? 'selected' : '' }}>{{ $name }}</option>
              @endforeach
            </select>
            @foreach ($errors->get('province') as $message)<p class="error">{{ $message }}</p>@endforeach
          </div>
          <div class="field{{ $errors->has('ward') ? ' has-error' : '' }}">
            <label class="label" for="ward">Phường / Xã</label>
            <select class="input" id="ward" name="ward" data-ward="1" data-selected="{{ $selectedWard }}">
              @foreach ($wards as $code => $name)
                <option value="{{ $code }}" {{ $selectedWard === (string) $code ? 'selected' : '' }}>{{ $name }}</option>
              @endforeach
            </select>
            @foreach ($errors->get('ward') as $message)<p class="error">{{ $message }}</p>@endforeach
          </div>
        </div>
        <x-shop.field name="street" label="Địa chỉ cụ thể" placeholder="Ví dụ: Số 12, ngõ 34 đường Trần Duy Hưng" autocomplete="address-line1" :value="$prefill['street'] ?? null" />
        <div class="field{{ $errors->has('note') ? ' has-error' : '' }}">
          <label class="label" for="note">Ghi chú cho đơn hàng</label>
          <textarea class="input" id="note" name="note" rows="2" placeholder="Ví dụ: giao giờ hành chính, gọi trước khi giao">{{ old('note') }}</textarea>
          @foreach ($errors->get('note') as $message)<p class="error">{{ $message }}</p>@endforeach
        </div>
      </section>
      <section class="panel">
        <h2 class="panel-title"><x-icon name="wallet" /> Phương thức thanh toán</h2>
        <div class="pay-options">
          @foreach ($payOptions as $value => [$label, $icon, $desc])
          <label class="pay-opt">
            <input type="radio" name="payment_method" value="{{ $value }}" {{ old('payment_method', 'cod') === $value ? 'checked' : '' }}>
            <span class="pay-ic"><x-icon :name="$icon" /></span>
            <span class="pay-txt"><b>{{ $label }}</b><small>{{ $desc }}</small></span>
            <span class="pay-check"><x-icon name="circle-check" /></span>
          </label>
          @endforeach
        </div>
        @foreach ($errors->get('payment_method') as $message)<p class="error">{{ $message }}</p>@endforeach
      </section>
    </div>
    <aside class="panel summary sticky">
      <h2>Đơn hàng <span class="muted">({{ count($lines) }} sản phẩm)</span></h2>
      <ul class="mini-lines">
        @foreach ($lines as $line)
        <li><span class="mini-img"><x-shop.product-img :p="$line['product']" /><em>{{ $line['qty'] }}</em></span><span class="mini-name">{{ $line['product']->name }}</span><b>{{ money($line['line_total']) }}</b></li>
        @endforeach
      </ul>
      <dl class="sum">
        <dt>Tạm tính</dt><dd>{{ money($subtotal) }}</dd>
        <dt>Phí vận chuyển</dt><dd>{{ $shipping ? money($shipping) : 'Miễn phí' }}</dd>
        <dt class="total">Tổng cộng</dt><dd class="total">{{ money($total) }}</dd>
      </dl>
      <button class="btn btn-primary btn-block btn-lg" type="submit">Đặt hàng</button>
      <p class="muted small center">Bằng việc đặt hàng, bạn đồng ý với <a href="{{ route('shop.terms') }}">Điều khoản sử dụng</a> và <a href="{{ route('shop.privacy') }}">Chính sách bảo mật</a>.</p>
      <a class="link center-block" href="{{ route('cart.view') }}"><x-icon name="arrow-left" /> Quay lại giỏ hàng</a>
    </aside>
  </form>
</div>
@endsection
