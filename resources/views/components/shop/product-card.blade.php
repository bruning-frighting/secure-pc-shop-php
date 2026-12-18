@props(['p'])
<article class="pcard">
  <a href="{{ route('shop.product', ['slug' => $p->slug]) }}" class="pcard-img">
    <x-shop.product-img :p="$p" />
    @if ($p->discountPercent())<span class="tag-sale">-{{ $p->discountPercent() }}%</span>@endif
    @if ($p->stock == 0)<span class="tag-out">Tạm hết hàng</span>@endif
  </a>
  <div class="pcard-body">
    <span class="pcard-brand">{{ $p->brand }}</span>
    <h3 class="pcard-name"><a href="{{ route('shop.product', ['slug' => $p->slug]) }}">{{ $p->name }}</a></h3>
    @if ($p->highlightList())
    <ul class="chips">@foreach ($p->highlightList() as $h)<li>{{ $h }}</li>@endforeach</ul>
    @endif
    <div class="pcard-price">
      <strong>{{ money($p->price) }}</strong>
      @if ($p->old_price && $p->old_price > $p->price)<del>{{ money($p->old_price) }}</del>@endif
    </div>
  </div>
  @if ($p->stock > 0 && !(auth()->user()?->is_admin))
  <form method="post" action="{{ route('cart.add') }}" class="pcard-add">
    @csrf
    <input type="hidden" name="product_id" value="{{ $p->id }}">
    <input type="hidden" name="back" value="{{ request()->getRequestUri() }}">
    <button class="icon-btn" type="submit" title="Thêm vào giỏ hàng" aria-label="Thêm {{ $p->name }} vào giỏ hàng"><x-icon name="shopping-cart" /></button>
  </form>
  @endif
</article>
