<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

use Illuminate\Database\Eloquent\Factories\HasFactory;

class Product extends Model
{
    use HasFactory;

    protected $table = 'products';

    public $timestamps = false;

    protected $fillable = [
        'category_id',
        'sku',
        'name',
        'slug',
        'brand',
        'short_desc',
        'description',
        'specs',
        'highlights',
        'price',
        'old_price',
        'stock',
        'warranty_months',
        'image',
        'is_active',
        'is_featured',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'price' => 'integer',
            'old_price' => 'integer',
            'stock' => 'integer',
            'warranty_months' => 'integer',
            'is_active' => 'boolean',
            'is_featured' => 'boolean',
            'created_at' => 'datetime',
        ];
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class, 'category_id');
    }

    public function images(): HasMany
    {
        return $this->hasMany(ProductImage::class, 'product_id')->where('is_active', true)->orderBy('sort_order');
    }

    public function reviews(): HasMany
    {
        return $this->hasMany(Review::class, 'product_id');
    }

    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }

    /** Phần trăm giảm giá so với giá cũ, 0 nếu không giảm. */
    public function discountPercent(): int
    {
        if (! $this->old_price || $this->old_price <= $this->price) {
            return 0;
        }

        return (int) round(($this->old_price - $this->price) / $this->old_price * 100);
    }

    /** @return list<string> các điểm nổi bật, phân tách bằng dấu phẩy trong cột highlights */
    public function highlightList(): array
    {
        return array_values(array_filter(array_map('trim', explode(',', (string) $this->highlights))));
    }

    /** @return list<array{0:string,1:string}> cặp [thông số, giá trị] từ cột specs (mỗi dòng "Tên: Giá trị") */
    public function specRows(): array
    {
        $rows = [];
        foreach (preg_split('/\R/', (string) $this->specs) ?: [] as $line) {
            if (! str_contains($line, ':')) {
                continue;
            }
            [$key, $value] = array_map('trim', explode(':', $line, 2));
            if ($key !== '') {
                $rows[] = [$key, $value];
            }
        }

        return $rows;
    }

    /** Tên file ảnh đại diện (ảnh đầu tiên đang hoạt động), hoặc null. */
    public function cover(): ?string
    {
        $first = $this->images()->first();

        return $first?->filename ?? $this->image;
    }
}
