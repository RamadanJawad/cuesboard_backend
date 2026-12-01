<?php

namespace App\Http\Resources\Home;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class HomeResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'stats'                => $this->resource['stats'],
            'live_matches'         => $this->resource['live_matches']->map(fn($match) => $this->liveMatch($match))->values(),
            'featured_tournaments' => $this->resource['featured_tournaments']->map(fn($competition) => $this->competition($competition))->values(),
            'popular_players'      => HomePlayerResource::collection($this->resource['popular_players'])->resolve($request),
            'latest_news'          => $this->resource['latest_news']->map(fn($article) => $this->article($article))->values(),
            'upcoming_tournaments' => $this->resource['upcoming_tournaments']->map(fn($competition) => $this->competition($competition))->values(),
            'section_status'       => $this->resource['section_status'],
        ];
    }

    private function liveMatch($match): array
    {
        return [
            'id'                => (int)$match->id,
            'competition_id'    => (int)$match->competition_id,
            'competition_name'  => $match->competition->name,
            'competition_type'  => $match->competition->type,
            'competition_cover' => $match->competition->cover,
            'competition_route' => $this->competitionRoute($match->competition),
            'game_type'         => $match->competition->game_type,
            'discipline'        => $match->competition->discipline,
            'win_condition'     => [
                'type'    => $match->competition->win_condition_type,
                'race_to' => $match->competition->race_to,
                'best_of' => $match->competition->best_of,
            ],
            'round_number'      => $match->round_number,
            'round_type'        => $match->round_type,
            'table_number'      => $match->table_number,
            'player_1'          => $this->livePlayer($match->player1, $match->player_1_score),
            'player_2'          => $this->livePlayer($match->player2, $match->player_2_score),
            'score'             => [
                'player_1' => (int)$match->player_1_score,
                'player_2' => (int)$match->player_2_score,
            ],
            'status'            => $match->status,
            'details_api'       => '/api/live-matches/' . $match->id,
        ];
    }

    private function livePlayer($player, int|string|null $score): ?array
    {
        if (!$player) {
            return null;
        }

        $countryCode = strtoupper((string)$player->country?->iso2);

        return [
            'id'           => (int)$player->id,
            'name'         => $player->full_name ?: $player->user?->name,
            'avatar_url'   => $player->image,
            'country_code' => preg_match('/^[A-Z]{2}$/', $countryCode) ? $countryCode : null,
            'score'        => (int)$score,
        ];
    }

    private function competition($competition): array
    {
        return [
            'id'                    => (int)$competition->id,
            'name'                  => $competition->name,
            'cover_image_url'       => $competition->cover,
            'organizer'             => $competition->organizer ? [
                'id'   => (int)$competition->organizer->id,
                'name' => $competition->organizer->name,
                'logo' => $competition->organizer->logo,
            ] : null,
            'city'                  => $competition->city,
            'country'               => $competition->country ? [
                'name' => $competition->country->name,
                'iso2' => $this->validCountryCode($competition->country->iso2),
            ] : null,
            'game_type'             => $competition->game_type,
            'discipline'            => $competition->discipline,
            'format'                => $competition->format,
            'start_date'            => $competition->start_date?->toDateString() ?? $competition->start_date,
            'end_date'              => $competition->end_date?->toDateString() ?? $competition->end_date,
            'timezone'              => $competition->timezone,
            'status'                => $competition->status,
            'process_status'        => $competition->process_status,
            'participants_count'    => (int)$competition->approved_players_count,
            'max_players'           => $competition->max_players,
            'entry_fee'             => $competition->entry_fee,
            'accepted_payment_methods' => $competition->enabledPaymentMethods(),
            'currency'              => $competition->currency,
            'registration_open'     => (bool)$competition->home_registration_open,
            'registration_deadline' => $competition->registration_deadline?->toDateString() ?? $competition->registration_deadline,
            'public_route'          => $this->competitionRoute($competition),
        ];
    }

    private function article($article): array
    {
        $plainText = html_entity_decode(strip_tags($article->description ?? ''), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $excerpt   = trim(preg_replace('/\s+/u', ' ', $plainText) ?? '');
        if ($excerpt === '') {
            $excerpt = null;
        } elseif (mb_strlen($excerpt) > 220) {
            $excerpt = mb_substr($excerpt, 0, 217) . '...';
        }

        return [
            'id'              => (int)$article->id,
            'title'           => $article->title,
            'slug'            => $article->slug,
            'cover_image_url' => $article->cover,
            'excerpt'         => $excerpt,
            'published_at'    => $article->published_at,
            'organizer'       => $article->organizer ? [
                'id'   => (int)$article->organizer->id,
                'name' => $article->organizer->name,
                'logo' => $article->organizer->logo,
            ] : null,
            'public_route'    => '/news/' . $article->slug,
        ];
    }

    private function competitionRoute($competition): string
    {
        return '/' . ($competition->type === 'league' ? 'leagues/' : 'tournaments/') . $competition->id;
    }

    private function validCountryCode(?string $value): ?string
    {
        $code = strtoupper((string)$value);

        return preg_match('/^[A-Z]{2}$/', $code) ? $code : null;
    }
}
