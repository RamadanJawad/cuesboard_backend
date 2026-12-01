<?php

namespace App\Http\Resources\Article;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ArticleDetailResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $isManagementRoute = $request->routeIs('organizer.articles.*', 'admin.articles.*');

        return [
            'id' => $this->id,
            'title' => $this->title,
            'slug' => $this->slug,
            'description' => $this->description,
            'cover' => $this->cover,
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
            'redirect' => $this->redirect_type ? [
                'type' => $this->redirect_type,
                'target_id' => $this->redirect_type === 'player'
                    ? $this->redirect_player_id
                    : $this->redirect_competition_id,
            ] : null,
            'status' => $this->when($isManagementRoute, $this->status),
            'is_featured' => $this->is_featured,
            'submitted_at' => $this->when($isManagementRoute, $this->submitted_at),
            'reviewed_at' => $this->when($isManagementRoute, $this->reviewed_at),
            'reviewed_by' => $this->when($isManagementRoute, $this->reviewed_by),
            'reviewer' => $this->when($isManagementRoute && $this->relationLoaded('reviewer'), fn () => $this->reviewer ? [
                'id' => $this->reviewer->id,
                'name' => $this->reviewer->name,
            ] : null),
            'rejection_reason' => $this->when($isManagementRoute, $this->rejection_reason),
            'published_at' => $this->published_at,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
