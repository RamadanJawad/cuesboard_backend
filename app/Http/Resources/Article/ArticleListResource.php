<?php

namespace App\Http\Resources\Article;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Str;

class ArticleListResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $plainText = html_entity_decode(strip_tags($this->description ?? ''), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return [
            'id' => $this->id,
            'title' => $this->title,
            'slug' => $this->slug,
            'cover' => $this->cover,
            'excerpt' => $this->description ? Str::limit(trim(preg_replace('/\s+/u', ' ', $plainText) ?? ''), 220, '') : null,
            'category' => $this->whenLoaded('category', fn () => $this->category ? [
                'id' => $this->category->id,
                'name' => $this->category->name,
                'slug' => $this->category->slug,
            ] : null),
            'organizer' => $this->whenLoaded('organizer', fn () => $this->organizer ? [
                'id' => $this->organizer->id,
                'name' => $this->organizer->name,
                'logo' => $this->organizer->logo,
            ] : null),
            'is_featured' => $this->is_featured,
            'published_at' => $this->published_at,
        ];
    }
}
