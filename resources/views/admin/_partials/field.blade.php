@php
    $type = $type ?? 'text';
    $placeholder = $placeholder ?? '';
    $inputmode = $inputmode ?? null;
    $help = $help ?? null;
    $multiline = $multiline ?? false;
    $rows = $rows ?? 6;
    $cls = $cls ?? 'input';
    $err = $errors->first($name);
@endphp
<div class="field{{ $err ? ' has-error' : '' }}">
  <label class="label" for="{{ $name }}">{{ $label }}</label>
  @if ($multiline)
    <textarea class="{{ $cls }}" id="{{ $name }}" name="{{ $name }}" rows="{{ $rows }}" placeholder="{{ $placeholder }}">{{ $value }}</textarea>
  @else
    <input class="{{ $cls }}" id="{{ $name }}" type="{{ $type }}" name="{{ $name }}" value="{{ $value }}" placeholder="{{ $placeholder }}"@if ($inputmode) inputmode="{{ $inputmode }}"@endif>
  @endif
  @if ($help)<p class="help">{{ $help }}</p>@endif
  @if ($err)<p class="error">{{ $err }}</p>@endif
</div>
