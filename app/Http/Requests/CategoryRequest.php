<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** Allowlist cho form danh mục (tương đương CategoryForm bản Flask). */
final class CategoryRequest extends FormRequest
{
    public const ICONS = [
        'laptop', 'pc-case', 'monitor', 'cpu', 'keyboard', 'mouse', 'headphones',
        'router', 'hard-drive', 'webcam', 'gamepad-2', 'cable',
    ];

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'min:2', 'max:100'],
            'icon' => ['required', 'string', 'in:'.implode(',', self::ICONS)],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:999'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
