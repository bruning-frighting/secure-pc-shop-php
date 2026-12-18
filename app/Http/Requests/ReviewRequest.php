<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class ReviewRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, array<int, string>> */
    public function rules(): array
    {
        return [
            'rating' => ['required', 'integer', 'between:1,5'],
            'content' => ['required', 'string', 'min:5', 'max:1000'],
        ];
    }

    public function messages(): array
    {
        return [
            'rating.required' => 'Đánh giá không hợp lệ (5-1000 ký tự).',
            'rating.integer' => 'Đánh giá không hợp lệ (5-1000 ký tự).',
            'rating.between' => 'Đánh giá không hợp lệ (5-1000 ký tự).',
            'content.required' => 'Đánh giá không hợp lệ (5-1000 ký tự).',
            'content.min' => 'Đánh giá không hợp lệ (5-1000 ký tự).',
            'content.max' => 'Đánh giá không hợp lệ (5-1000 ký tự).',
            'content.string' => 'Đánh giá không hợp lệ (5-1000 ký tự).',
        ];
    }
}
