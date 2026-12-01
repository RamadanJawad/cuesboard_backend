<?php

namespace App\Http\Requests\Article;

class AdminArticleCategoryListRequest extends AdminArticleRequest
{
    public function rules(): array
    {
        return [
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:50'],
            'page' => ['sometimes', 'integer', 'min:1'],
        ];
    }
}
