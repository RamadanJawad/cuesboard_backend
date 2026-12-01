<?php

namespace App\Http\Requests\Article;

class SetArticleFeaturedRequest extends AdminArticleRequest
{
    public function rules(): array
    {
        return ['is_featured' => ['required', 'boolean']];
    }
}
