<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\ReviewRequest;
use App\Models\Category;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\Review;
use App\Services\SecurityLog;
use App\Support\Like;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Trang bán hàng công khai: trang chủ, danh mục, tìm kiếm, chi tiết sản phẩm, đánh giá.
 */
class ShopController extends Controller
{
    private const PER_PAGE = 12;

    /** Danh sách trắng cho tham số sắp xếp (A05): không bao giờ ghép chuỗi người dùng vào SQL. */
    private const SORTS = ['new', 'price_asc', 'price_desc', 'name'];

    public function home(): View
    {
        $active = Product::query()->where('is_active', true);

        $featured = (clone $active)->where('is_featured', true)->orderBy('id')->limit(10)->get();
        $deals = (clone $active)->whereNotNull('old_price')
            ->orderByRaw('(old_price - price) DESC')
            ->limit(10)
            ->get();
        $categories = Category::query()->where('is_active', true)->orderBy('sort_order')->orderBy('id')->get();

        $sections = [];
        foreach ($categories as $category) {
            $rows = (clone $active)->where('category_id', $category->id)
                ->orderByDesc('is_featured')
                ->orderByDesc('price')
                ->limit(10)
                ->get();
            if ($rows->isNotEmpty()) {
                $sections[] = ['category' => $category, 'rows' => $rows];
            }
        }

        $brands = $this->brandsOf((clone $active));

        return view('shop.home', [
            'featured' => $featured,
            'deals' => $deals,
            'categories' => $categories,
            'sections' => $sections,
            'brands' => $brands,
        ]);
    }

    public function category(Request $request, string $slug): View
    {
        $category = Category::query()->where('slug', $slug)->where('is_active', true)->firstOrFail();
        $query = Product::query()->where('category_id', $category->id)->where('is_active', true);

        return $this->listing($request, $query, $category->name, $category);
    }

    public function search(Request $request): View
    {
        $term = mb_substr(trim((string) $request->query('q', '')), 0, 100);
        $query = Product::query()->where('is_active', true);
        if ($term !== '') {
            $like = '%'.Like::escape($term).'%';
            $query->where(function (Builder $w) use ($like): void {
                $w->whereRaw("name LIKE ? ESCAPE '\\'", [$like])
                    ->orWhereRaw("brand LIKE ? ESCAPE '\\'", [$like])
                    ->orWhereRaw("sku LIKE ? ESCAPE '\\'", [$like]);
            });
        }

        return $this->listing(
            $request,
            $query,
            $term !== '' ? 'Kết quả tìm kiếm cho "'.$term.'"' : 'Tất cả sản phẩm',
        );
    }

    public function product(string $slug): View
    {
        $product = Product::query()->where('slug', $slug)->where('is_active', true)->firstOrFail();
        $reviews = Review::query()->where('product_id', $product->id)
            ->with('user')
            ->orderByDesc('created_at')
            ->limit(50)
            ->get();
        $related = Product::query()
            ->where('category_id', $product->category_id)
            ->where('id', '!=', $product->id)
            ->where('is_active', true)
            ->limit(4)
            ->get();
        $avg = $reviews->isNotEmpty() ? round($reviews->avg('rating'), 1) : null;

        return view('shop.product', [
            'p' => $product,
            'reviews' => $reviews,
            'related' => $related,
            'avg' => $avg,
        ]);
    }

    public function addReview(ReviewRequest $request, string $slug): RedirectResponse
    {
        $product = Product::query()->where('slug', $slug)->where('is_active', true)->firstOrFail();
        $user = $request->user();

        // Chỉ người đã THỰC SỰ mua (đơn đã thanh toán hoặc đã giao xong) mới được đánh giá (chống đánh giá ảo):
        // đặt đơn rồi hủy / bỏ không trả tiền thì không được đánh giá.
        $bought = OrderItem::query()
            ->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->where('orders.user_id', $user->id)
            ->where('order_items.product_id', $product->id)
            ->where('orders.status', '!=', 'cancelled')
            ->where(fn ($q) => $q->where('orders.payment_status', 'paid')->orWhere('orders.status', 'completed'))
            ->exists();
        if (! $bought) {
            return redirect()->route('shop.product', $slug)
                ->with('warning', 'Bạn chỉ có thể đánh giá sản phẩm đã mua.');
        }

        // Nội dung lưu nguyên văn; Blade {{ }} tự escape khi hiển thị (chống Stored XSS).
        Review::query()->create([
            'product_id' => $product->id,
            'user_id' => $user->id,
            'rating' => (int) $request->validated('rating'),
            'content' => trim((string) $request->validated('content')),
            'created_at' => now(),
        ]);
        SecurityLog::event('review_created', 'product='.$product->id, $user->id);

        return redirect()->route('shop.product', $slug)
            ->with('success', 'Cảm ơn bạn đã đánh giá!');
    }

    public function privacy(): View
    {
        return view('shop.privacy');
    }

    public function terms(): View
    {
        return view('shop.terms');
    }

    public function returns(): View
    {
        return view('shop.returns');
    }

    public function credits(): View
    {
        $rows = ProductImage::query()
            ->with('product')
            ->where('is_active', true)
            ->where('credit', '!=', '')
            ->get()
            ->filter(fn (ProductImage $img) => $img->product !== null)
            ->sortBy(fn (ProductImage $img) => $img->product->name)
            ->values();

        return view('shop.credits', ['rows' => $rows]);
    }

    private function listing(Request $request, Builder $query, string $title, ?Category $category = null): View
    {
        $brand = mb_substr(trim((string) $request->query('brand', '')), 0, 60);
        $minPrice = $this->intArg($request, 'min');
        $maxPrice = $this->intArg($request, 'max');
        $sort = (string) $request->query('sort', 'new');
        $sort = in_array($sort, self::SORTS, true) ? $sort : 'new';
        $page = $this->intArg($request, 'page', 1, 1000) ?? 1;

        $brands = $this->brandsOf(clone $query);

        if ($brand !== '') {
            $query->where('brand', $brand);
        }
        if ($minPrice !== null) {
            $query->where('price', '>=', $minPrice);
        }
        if ($maxPrice !== null) {
            $query->where('price', '<=', $maxPrice);
        }
        match ($sort) {
            'price_asc' => $query->orderBy('price')->orderBy('id'),
            'price_desc' => $query->orderByDesc('price')->orderBy('id'),
            'name' => $query->orderBy('name')->orderBy('id'),
            default => $query->orderByDesc('created_at')->orderByDesc('id'),
        };

        /** @var LengthAwarePaginator $pagination */
        $pagination = $query->paginate(perPage: self::PER_PAGE, page: $page);

        return view('shop.list', [
            'title' => $title,
            'category' => $category,
            'pagination' => $pagination,
            'products' => $pagination->items(),
            'pageNumbers' => $this->pageNumbers($pagination->currentPage(), $pagination->lastPage()),
            'brands' => $brands,
            'brand' => $brand,
            'sort' => $sort,
            'minPrice' => $minPrice,
            'maxPrice' => $maxPrice,
            'listUrl' => fn (array $changes): string => $request->fullUrlWithQuery($changes),
        ]);
    }

    /** @return array<int,string> */
    private function brandsOf(Builder $query): array
    {
        return $query->whereNotNull('brand')->where('brand', '!=', '')
            ->distinct()
            ->orderBy('brand')
            ->pluck('brand')
            ->map(fn ($b) => (string) $b)
            ->values()
            ->all();
    }

    /** Đọc số nguyên từ query string, kẹp vào [lo, hi]; trả về null nếu không hợp lệ (như _int_arg của Flask). */
    private function intArg(Request $request, string $name, ?int $default = null, int $lo = 0, int $hi = 1_000_000_000_000): ?int
    {
        $raw = $request->query($name);
        if (! is_string($raw) || preg_match('/^\s*[+-]?\d{1,18}\s*$/', $raw) !== 1) {
            return $default;
        }

        return max($lo, min($hi, (int) $raw));
    }

    /**
     * Số trang hiển thị: trang đầu/cuối, lân cận trang hiện tại; null là dấu "…".
     *
     * @return array<int,int|null>
     */
    private function pageNumbers(int $current, int $last): array
    {
        $out = [];
        $prev = 0;
        for ($p = 1; $p <= $last; $p++) {
            if ($p <= 2 || $p > $last - 2 || abs($p - $current) <= 2) {
                if ($prev !== 0 && $p - $prev > 1) {
                    $out[] = null;
                }
                $out[] = $p;
                $prev = $p;
            }
        }

        return $out;
    }
}
