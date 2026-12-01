<?php

namespace App\Http\Resources\Article;

use Illuminate\Http\Request;

class ArticleManagementListResource extends ArticleListResource
{
    public function toArray(Request $request): array
    {
        return parent::toArray($request) + [
            'status' => $this->status,
            'submitted_at' => $this->submitted_at,
            'reviewed_at' => $this->reviewed_at,
            'rejection_reason' => $this->rejection_reason,
        ];
    }
}
