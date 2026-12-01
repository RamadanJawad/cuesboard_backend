<?php

namespace App\Models\Competition;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Tag extends Model
{
    protected $fillable = ['name', 'slug'];

    public function competitions(): BelongsToMany
    {
        return $this->belongsToMany(Competition::class, 'competition_tag');
    }
}
