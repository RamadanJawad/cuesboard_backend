<?php

namespace App\Http\Requests\Article;

use Illuminate\Validation\Rule;

class StoreArticleRequest extends OrganizerArticleRequest
{
    public function rules(): array
    {
        return [
            'article_category_id' => ['nullable', 'integer', Rule::exists('article_categories', 'id')->where('is_active', true)],
            'title' => ['nullable', 'string', 'max:180'],
            'description' => ['nullable', 'string', 'max:500000'],
            'cover' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:10240'],
            'redirect_type' => ['nullable', Rule::in(['player', 'tournament', 'league'])],
            'redirect_player_id' => ['nullable', 'integer', 'required_if:redirect_type,player', 'prohibited_unless:redirect_type,player', 'exists:players,id'],
            'redirect_competition_id' => [
                'nullable', 'integer', 'required_if:redirect_type,tournament,league',
                'prohibited_unless:redirect_type,tournament,league',
                Rule::exists('competitions', 'id')->where('type', $this->input('redirect_type')),
            ],
        ];
    }
}
