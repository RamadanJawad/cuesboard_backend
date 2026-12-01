<?php

namespace App\Http\Requests\Article;

use Illuminate\Foundation\Http\FormRequest;

abstract class OrganizerArticleRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return (bool) $user?->is_organizer && $user->organizer()->exists();
    }
}
