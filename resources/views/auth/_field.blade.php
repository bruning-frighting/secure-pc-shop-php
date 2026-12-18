<div class="field{{ $errors->has($name) ? ' has-error' : '' }}">
  <label class="label" for="{{ $name }}">{{ $label }}</label>
  @if (($type ?? 'text') === 'password')
  <div class="pw-wrap"><input type="password" name="{{ $name }}" id="{{ $name }}" class="input" placeholder="{{ $placeholder ?? '' }}" autocomplete="{{ $autocomplete ?? '' }}"><button type="button" class="pw-toggle" data-toggle-password aria-label="Hiện mật khẩu"><x-icon name="eye"/></button></div>
  @else
  <input type="{{ $type ?? 'text' }}" name="{{ $name }}" id="{{ $name }}" class="input" value="{{ old($name, $value ?? '') }}" placeholder="{{ $placeholder ?? '' }}" autocomplete="{{ $autocomplete ?? '' }}"@if (! empty($inputmode)) inputmode="{{ $inputmode }}"@endif>
  @endif
  @if (! empty($help))<p class="help">{{ $help }}</p>@endif
  @error($name)<p class="error">{{ $message }}</p>@enderror
</div>
