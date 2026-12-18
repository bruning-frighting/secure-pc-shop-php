@php
    $selected = $selected ?? null;
    $err = $errors->first($name);
    $current = old($name, $selected);
@endphp
<div class="field{{ $err ? ' has-error' : '' }}">
  <label class="label" for="{{ $name }}">{{ $label }}</label>
  <select class="input" id="{{ $name }}" name="{{ $name }}">
    @foreach ($options as $optValue => $optText)
      <option value="{{ $optValue }}" @selected((string) $current === (string) $optValue)>{{ $optText }}</option>
    @endforeach
  </select>
  @if ($err)<p class="error">{{ $err }}</p>@endif
</div>
