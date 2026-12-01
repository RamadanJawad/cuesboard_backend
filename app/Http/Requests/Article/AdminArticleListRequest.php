<?php

namespace App\Http\Requests\Article;

class AdminArticleListRequest extends AdminArticleRequest
{
    public function rules(): array
    {
        return [
            'status'              => ['sometimes', 'in:draft,pending_review,published,rejected'],
            'article_category_id' => ['sometimes', 'integer', 'exists:article_categories,id'],
            'organizer_id'        => ['sometimes', 'integer', 'exists:organizers,id'],
            'is_featured'         => ['sometimes', 'boolean'],
            'search'              => ['sometimes', 'string', 'max:180'],
            'submitted_from'      => ['sometimes', 'date'],
            'submitted_to'        => ['sometimes', 'date', 'after_or_equal:submitted_from'],
            'per_page'            => ['sometimes', 'integer', 'min:1', 'max:50'],
            'page'                => ['sometimes', 'integer', 'min:1'],
        ];
    }
}
