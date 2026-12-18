@php($categories = ['success' => 'circle-check', 'danger' => 'circle-x', 'warning' => 'triangle-alert', 'info' => 'info'])
@if (collect(array_keys($categories))->contains(fn ($cat) => session()->has($cat)))
  <div class="flashes">
    @foreach ($categories as $cat => $icon)
      @if (session()->has($cat))
        <div class="alert alert-{{ $cat }}" role="status">
          <x-icon :name="$icon" />
          <span>{{ session($cat) }}</span>
        </div>
      @endif
    @endforeach
  </div>
@endif
