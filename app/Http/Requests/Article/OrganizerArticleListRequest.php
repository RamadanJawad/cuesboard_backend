<?php

namespace App\Http\Requests\Article;

class OrganizerArticleListRequest extends OrganizerArticleRequest
{
    public function rules(): array
    {
        return [
            'status'              => ['sometimes', 'in:draft,pending_review,published,rejected'],
            'article_category_id' => ['sometimes', 'integer', 'exists:article_categories,id'],
            'search'              => ['sometimes', 'string', 'max:180'],
            'per_page'            => ['sometimes', 'integer', 'min:1', 'max:50'],
            'page'                => ['sometimes', 'integer', 'min:1'],
        ];
    }
}
