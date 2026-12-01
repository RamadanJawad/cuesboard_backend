<?php

namespace App\Http\Requests\Article;

use Illuminate\Validation\Rule;

class UpdateArticleCategoryRequest extends AdminArticleRequest
{
    public function rules(): array
    {
        $category = $this->route('category');

        return [
            'name' => ['sometimes', 'required', 'string', 'max:150'],
            'slug' => ['sometimes', 'nullable', 'string', 'max:180', Rule::unique('article_categories', 'slug')->ignore($category)],
            'description' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
