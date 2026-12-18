@props(['name', 'class' => ''])
<svg class="ic {{ $class }}" aria-hidden="true"><use href="{{ asset('img/icons.svg') }}#i-{{ $name }}"></use></svg>
