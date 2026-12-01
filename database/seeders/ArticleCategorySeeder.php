<?php

namespace Database\Seeders;

use App\Models\Article\ArticleCategory;
use Illuminate\Database\Seeder;

class ArticleCategorySeeder extends Seeder
{
    public function run(): void
    {
        $categories = [
            ['name' => 'Announcements', 'slug' => 'announcements'],
            ['name' => 'Tournament News', 'slug' => 'tournament-news'],
            ['name' => 'Player Stories', 'slug' => 'player-stories'],
            ['name' => 'Interviews', 'slug' => 'interviews'],
            ['name' => 'Tips & Training', 'slug' => 'tips-training'],
            ['name' => 'Community', 'slug' => 'community'],
        ];

        foreach ($categories as $category) {
            ArticleCategory::firstOrCreate(
                ['slug' => $category['slug']],
                ['name' => $category['name'], 'is_active' => true],
            );
        }
    }
}
