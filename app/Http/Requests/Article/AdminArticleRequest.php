<?php

namespace App\Http\Requests\Article;

use Illuminate\Foundation\Http\FormRequest;

abstract class AdminArticleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return in_array($this->user()?->type, ['admin', 'management'], true)
            && $this->user()?->status === 'ACTIVE';
    }
}
