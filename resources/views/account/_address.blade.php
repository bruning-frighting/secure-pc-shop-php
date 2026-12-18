@php
    $selProvince = old('province', $address['province'] ?? '');
    $selWard = old('ward', $address['ward'] ?? '');
@endphp
<div class="grid-2" data-address data-src="{{ asset('data/vn-address.json') }}">
  <div class="field{{ $errors->has('province') ? ' has-error' : '' }}">
    <label class="label" for="province">Tỉnh / Thành phố</label>
    <select name="province" id="province" class="input" data-province="1">
      @foreach (\App\Support\Address::provinceChoices() as $code => $name)
        <option value="{{ $code }}" @selected((string) $selProvince === (string) $code)>{{ $name }}</option>
      @endforeach
    </select>
    @error('province')<p class="error">{{ $message }}</p>@enderror
  </div>
  <div class="field{{ $errors->has('ward') ? ' has-error' : '' }}">
    <label class="label" for="ward">Phường / Xã</label>
    <select name="ward" id="ward" class="input" data-ward="1" data-selected="{{ $selWard }}">
      @foreach (\App\Support\Address::wardChoices((string) $selProvince) as $code => $name)
        <option value="{{ $code }}" @selected((string) $selWard === (string) $code)>{{ $name }}</option>
      @endforeach
    </select>
    @error('ward')<p class="error">{{ $message }}</p>@enderror
  </div>
</div>
@include('auth._field', ['name' => 'street', 'label' => 'Số nhà, tên đường', 'value' => $address['street'] ?? '', 'placeholder' => 'Ví dụ: Số 12, ngõ 34 đường Trần Duy Hưng', 'autocomplete' => 'address-line1'])
