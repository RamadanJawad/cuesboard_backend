<?php

namespace App\Http\Requests\Article;

class RejectArticleRequest extends AdminArticleRequest
{
    public function rules(): array
    {
        return ['reason' => ['required', 'string', 'max:5000']];
    }
}
