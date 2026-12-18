<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Support\ImageUploader;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/** Allowlist cho form sản phẩm (tương đương ProductForm bản Flask). */
final class ProductRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $productId = $this->route('pid');

        return [
            'name' => ['required', 'string', 'min:3', 'max:200'],
            'sku' => [
                'required', 'string', 'regex:/^[A-Z0-9\-]{3,50}$/',
                $productId === null
                    ? Rule::unique('products', 'sku')
                    : Rule::unique('products', 'sku')->ignore((int) $productId),
            ],
            'brand' => ['required', 'string', 'min:1', 'max:60'],
            'category_id' => ['required', 'integer', 'exists:categories,id'],
            'price' => ['required', 'integer', 'min:1000', 'max:2000000000'],
            'old_price' => ['nullable', 'integer', 'min:0', 'max:2000000000'],
            'stock' => ['required', 'integer', 'min:0', 'max:100000'],
            'warranty_months' => ['required', 'integer', 'min:0', 'max:120'],
            'highlights' => ['nullable', 'string', 'max:300'],
            'short_desc' => ['nullable', 'string', 'max:300'],
            'description' => ['nullable', 'string', 'max:8000'],
            'specs' => ['nullable', 'string', 'max:5000'],
            'is_active' => ['sometimes', 'boolean'],
            'is_featured' => ['sometimes', 'boolean'],
            'images' => ['sometimes', 'array', 'max:'.ImageUploader::MAX_IMAGES],
            'images.*' => ['file', 'max:2048'],
        ];
    }

    public function messages(): array
    {
        return [
            'sku.unique' => 'Mã SKU đã tồn tại.',
            'sku.regex' => 'Mã SKU chỉ gồm chữ hoa, số và dấu gạch ngang (3–50 ký tự).',
            'images.max' => 'Mỗi lần tải tối đa '.ImageUploader::MAX_IMAGES.' ảnh.',
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $v): void {
            $price = $this->input('price');
            $oldPrice = $this->input('old_price');

            // Giá niêm yết (nếu có) phải không nhỏ hơn giá bán; 0/trống bỏ qua như bản Flask.
            if (is_numeric($price) && is_numeric($oldPrice) && (int) $oldPrice > 0 && (int) $oldPrice < (int) $price) {
                $v->errors()->add('old_price', 'Giá niêm yết phải lớn hơn hoặc bằng giá bán.');
            }
        });
    }
}
