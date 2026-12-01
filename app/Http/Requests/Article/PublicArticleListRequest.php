<?php

namespace App\Http\Requests\Article;

use Illuminate\Foundation\Http\FormRequest;

class PublicArticleListRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'article_category_id' => ['sometimes', 'integer', 'exists:article_categories,id'],
            'category' => ['sometimes', 'string', 'max:180'],
            'is_featured' => ['sometimes', 'boolean'],
            'search' => ['sometimes', 'string', 'max:180'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:50'],
            'page' => ['sometimes', 'integer', 'min:1'],
        ];
    }
}
