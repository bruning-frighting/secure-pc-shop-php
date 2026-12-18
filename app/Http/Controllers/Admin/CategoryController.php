<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\CategoryRequest;
use App\Models\Category;
use App\Services\SecurityLog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Str;
use Illuminate\View\View;

final class CategoryController extends Controller
{
    public function index(): View
    {
        $categories = Category::query()
            ->withCount('products')
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        return view('admin.categories', ['categories' => $categories]);
    }

    public function store(CategoryRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $slug = $this->slugFor($data['name']);

        if (Category::query()->where('slug', $slug)->exists()) {
            return back()->withInput()->with('danger', 'Danh mục đã tồn tại.');
        }

        $category = new Category();
        $category->name = $data['name'];
        $category->slug = $slug;
        $category->icon = $data['icon'];
        $category->sort_order = (int) ($data['sort_order'] ?? 0);
        $category->is_active = (bool) ($data['is_active'] ?? false);
        $category->save();

        SecurityLog::event('category_created', $category->id.' '.$category->slug, $request->user()->id);

        return redirect()->route('admin.categories')->with('success', 'Đã thêm danh mục.');
    }

    public function edit(int $cid): View
    {
        return view('admin.category_form', ['category' => Category::query()->findOrFail($cid)]);
    }

    public function update(CategoryRequest $request, int $cid): RedirectResponse
    {
        $category = Category::query()->findOrFail($cid);
        $data = $request->validated();

        // Slug giữ nguyên khi sửa để không làm hỏng URL đã chia sẻ.
        $category->name = $data['name'];
        $category->icon = $data['icon'];
        $category->sort_order = (int) ($data['sort_order'] ?? 0);
        $category->is_active = (bool) ($data['is_active'] ?? false);
        $category->save();

        SecurityLog::event('category_updated', $category->id.' '.$category->slug, $request->user()->id);

        return redirect()->route('admin.categories')->with('success', 'Đã lưu danh mục.');
    }

    private function slugFor(string $name): string
    {
        $base = mb_substr(Str::slug(str_replace(['đ', 'Đ'], ['d', 'D'], $name)), 0, 100);

        return $base !== '' ? $base : 'danh-muc-'.bin2hex(random_bytes(2));
    }
}
