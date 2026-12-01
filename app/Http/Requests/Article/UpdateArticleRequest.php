<?php

namespace App\Http\Requests\Article;

use Illuminate\Validation\Rule;

class UpdateArticleRequest extends OrganizerArticleRequest
{
    public function rules(): array
    {
        return [
            'article_category_id' => ['sometimes', 'nullable', 'integer', Rule::exists('article_categories', 'id')->where('is_active', true)],
            'title' => ['sometimes', 'nullable', 'string', 'max:180'],
            'description' => ['sometimes', 'nullable', 'string', 'max:500000'],
            'cover' => ['sometimes', 'nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:10240'],
            'redirect_type' => ['sometimes', 'nullable', Rule::in(['player', 'tournament', 'league'])],
            'redirect_player_id' => ['sometimes', 'nullable', 'integer', 'required_if:redirect_type,player', 'prohibited_unless:redirect_type,player', 'exists:players,id'],
            'redirect_competition_id' => [
                'sometimes', 'nullable', 'integer', 'required_if:redirect_type,tournament,league',
                'prohibited_unless:redirect_type,tournament,league',
                Rule::exists('competitions', 'id')->where('type', $this->input('redirect_type')),
            ],
        ];
    }
}
