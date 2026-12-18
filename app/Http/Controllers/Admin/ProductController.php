<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\ProductRequest;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductImage;
use App\Services\SecurityLog;
use App\Support\ImageUploader;
use App\Support\Like;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;
use InvalidArgumentException;
use Throwable;

final class ProductController extends Controller
{
    public function index(Request $request): View
    {
        $term = mb_substr(trim((string) $request->query('q', '')), 0, 100);
        $catId = $request->integer('danh_muc') ?: null;
        $state = (string) $request->query('trang_thai', '');

        $query = Product::query()->with(['category', 'images']);

        if ($term !== '') {
            $like = '%'.Like::escape($term).'%';
            $query->where(function (Builder $w) use ($like): void {
                $w->whereRaw("name LIKE ? ESCAPE '\\'", [$like])
                    ->orWhereRaw("sku LIKE ? ESCAPE '\\'", [$like])
                    ->orWhereRaw("brand LIKE ? ESCAPE '\\'", [$like]);
            });
        }
        if ($catId !== null) {
            $query->where('category_id', $catId);
        }
        if ($state === 'an') {
            $query->where('is_active', false);
        } elseif ($state === 'sap-het') {
            $query->where('stock', '<=', 5);
        }

        return view('admin.products', [
            'products' => $query->orderByDesc('created_at')->limit(300)->get(),
            'categories' => $this->categories(),
            'term' => $term,
            'catId' => $catId,
            'state' => $state,
        ]);
    }

    public function create(): View
    {
        return view('admin.product_form', ['product' => null, 'categories' => $this->categories()]);
    }

    public function store(ProductRequest $request): RedirectResponse
    {
        return $this->persist($request, null);
    }

    public function edit(int $pid): View
    {
        $product = Product::with('images')->findOrFail($pid);

        return view('admin.product_form', ['product' => $product, 'categories' => $this->categories()]);
    }

    public function update(ProductRequest $request, int $pid): RedirectResponse
    {
        return $this->persist($request, Product::findOrFail($pid));
    }

    public function toggle(Request $request, int $pid): RedirectResponse
    {
        $product = Product::findOrFail($pid);
        $product->is_active = ! $product->is_active;
        $product->save();

        SecurityLog::event('product_toggled', $product->id.' active='.($product->is_active ? 'True' : 'False'), $request->user()->id);

        // N6: luôn quay về danh sách, không tin Referer (chống open redirect).
        return redirect()->route('admin.products')->with('info', 'Đã cập nhật trạng thái hiển thị.');
    }

    /** action ∈ {xoa, dai-dien} (ràng buộc ở route). xoa = ẩn ảnh; dai-dien = đặt ảnh bìa. */
    public function image(Request $request, int $pid, int $iid, string $action): RedirectResponse
    {
        $product = Product::findOrFail($pid);
        $image = ProductImage::query()
            ->where('id', $iid)
            ->where('product_id', $pid)
            ->where('is_active', true)
            ->firstOrFail();

        if ($action === 'xoa') {
            $image->is_active = false;
            $image->save();
            if ($product->image === $image->filename) {
                $product->image = null;
            }
            $product->save();
            $message = 'Đã ẩn ảnh.';
        } else {
            $product->image = $image->filename;
            $product->save();
            $message = 'Đã đặt ảnh đại diện.';
        }

        SecurityLog::event('product_image_'.$action, $product->id.' img='.$image->id, $request->user()->id);

        return redirect()->route('admin.product_edit', $pid)->with('success', $message);
    }

    private function persist(ProductRequest $request, ?Product $existing): RedirectResponse
    {
        $data = $request->validated();
        $adminId = (int) $request->user()->id;
        $isNew = $existing === null;
        $product = $existing ?? new Product();

        $files = array_values(array_filter(
            (array) $request->file('images', []),
            fn ($f): bool => $f instanceof UploadedFile,
        ));

        $existingCount = $isNew ? 0 : ProductImage::query()->where('product_id', $product->id)->where('is_active', true)->count();
        if ($existingCount + count($files) > ImageUploader::MAX_IMAGES) {
            return back()->withInput()->with('danger', 'Mỗi sản phẩm tối đa '.ImageUploader::MAX_IMAGES.' ảnh.');
        }

        // Kiểm tra và mã hóa toàn bộ ảnh trước khi ghi gì vào đĩa/DB.
        try {
            $encoded = array_map(fn (UploadedFile $f): string => ImageUploader::encode($f), $files);
        } catch (InvalidArgumentException $e) {
            return back()->withInput()->with('danger', $e->getMessage());
        }

        $written = [];
        try {
            foreach ($encoded as $bytes) {
                $written[] = ImageUploader::store($bytes);
            }

            DB::transaction(function () use ($data, $product, $isNew, $written, $adminId): void {
                if ($isNew) {
                    $product->slug = $this->slugFor($data['name']);
                }
                $this->fill($product, $data);
                $product->save();

                $next = (int) ProductImage::query()->where('product_id', $product->id)->max('sort_order') + 1;
                foreach ($written as $filename) {
                    ProductImage::query()->create([
                        'product_id' => $product->id,
                        'filename' => $filename,
                        'alt' => $product->name,
                        'sort_order' => $next++,
                    ]);
                }

                SecurityLog::event(
                    'product_saved',
                    $product->id.' sku='.$product->sku.' price='.$product->price.' stock='.$product->stock,
                    $adminId,
                );
            });
        } catch (Throwable $e) {
            foreach ($written as $filename) {
                @unlink(public_path('uploads'.DIRECTORY_SEPARATOR.$filename));
            }
            throw $e;
        }

        return redirect()->route('admin.product_edit', $product->id)
            ->with('success', $isNew ? 'Đã thêm sản phẩm.' : 'Đã lưu sản phẩm.');
    }

    /** Gán từng trường tường minh; không bao giờ gán hàng loạt từ request. */
    private function fill(Product $p, array $d): void
    {
        $p->name = $d['name'];
        $p->sku = $d['sku'];
        $p->brand = $d['brand'];
        $p->category_id = (int) $d['category_id'];
        $p->price = (int) $d['price'];
        $oldPrice = $d['old_price'] ?? null;
        $p->old_price = $oldPrice === null ? null : (int) $oldPrice;
        $p->stock = (int) $d['stock'];
        $p->warranty_months = (int) $d['warranty_months'];
        $p->highlights = (string) ($d['highlights'] ?? '');
        $p->short_desc = (string) ($d['short_desc'] ?? '');
        $p->description = (string) ($d['description'] ?? '');
        $p->specs = (string) ($d['specs'] ?? '');
        $p->is_active = (bool) ($d['is_active'] ?? false);
        $p->is_featured = (bool) ($d['is_featured'] ?? false);
    }

    private function slugFor(string $name): string
    {
        $base = mb_substr(Str::slug(str_replace(['đ', 'Đ'], ['d', 'D'], $name)), 0, 200);

        return ($base !== '' ? $base : 'san-pham').'-'.bin2hex(random_bytes(2));
    }

    /** @return \Illuminate\Database\Eloquent\Collection<int, Category> */
    private function categories()
    {
        return Category::query()->orderBy('sort_order')->orderBy('id')->get();
    }
}
