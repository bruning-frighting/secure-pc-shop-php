@props(['name', 'label', 'placeholder' => '', 'autocomplete' => null, 'inputmode' => null, 'help' => null, 'type' => 'text', 'value' => null])
@php($current = old($name, $value))
<div class="field{{ $errors->has($name) ? ' has-error' : '' }}">
  <label class="label" for="{{ $name }}">{{ $label }}</label>
  <input class="input" id="{{ $name }}" type="{{ $type }}" name="{{ $name }}" value="{{ $current }}" placeholder="{{ $placeholder }}"@if ($autocomplete) autocomplete="{{ $autocomplete }}"@endif @if ($inputmode) inputmode="{{ $inputmode }}"@endif>
  @if ($help)<p class="help">{{ $help }}</p>@endif
  @foreach ($errors->get($name) as $message)<p class="error">{{ $message }}</p>@endforeach
</div>
