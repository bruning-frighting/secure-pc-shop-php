@props(['p'])
@if ($cover = $p->cover())
<img src="{{ asset('uploads/'.$cover) }}" alt="{{ $p->name }}" loading="lazy" decoding="async">
@else
<span class="img-placeholder"><x-icon :name="$p->category->icon" /></span>
@endif
