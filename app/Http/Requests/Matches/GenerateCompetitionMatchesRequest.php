<?php

namespace App\Http\Requests\Matches;

use App\Models\Competition\Competition;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class GenerateCompetitionMatchesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->is_organizer
            && $this->user()->organizer()->exists();
    }

    public function rules(): array
    {
        if ($this->isLeagueCompetition()) {
            return [
                'competition_id' => ['required', 'integer', Rule::exists('competitions', 'id')],
                'matches' => ['prohibited'],
                'schedule_matches' => ['sometimes', 'boolean'],
            ];
        }

        $roundTypes = [
            'round_of_256', 'round_of_128', 'round_of_64', 'round_of_32', 'round_of_16',
            'quarter_final', 'semi_final', 'final', 'regular_round',
        ];

        return [
            'competition_id' => ['required', 'integer', Rule::exists('competitions', 'id')],
            'matches' => ['required', 'array', 'list', 'min:1'],
            'schedule_matches' => ['prohibited'],
            'matches.*' => ['required', 'array'],
            'matches.*.match_number' => ['required', 'integer', 'min:1', 'distinct'],
            'matches.*.round_number' => ['required', 'integer', 'min:1'],
            'matches.*.round_type' => ['required', Rule::in($roundTypes)],
            'matches.*.player_1_id' => ['sometimes', 'nullable', 'integer', Rule::exists('players', 'id')],
            'matches.*.player_2_id' => ['sometimes', 'nullable', 'integer', Rule::exists('players', 'id')],
            'matches.*.is_player_2_bye' => ['required', 'boolean'],
            'matches.*.winner_plays_against_winner_of_match_number' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'matches.*.winner_next_match_number' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'matches.*.loser_next_match_number' => ['sometimes', 'nullable', 'integer', 'min:1'],

            // Generation owns these fields. Accepting client values could bypass generated defaults/schedules.
            'matches.*.bracket_side' => ['prohibited'],
            'matches.*.player_1_source_match_id' => ['prohibited'],
            'matches.*.player_1_source_result' => ['prohibited'],
            'matches.*.player_2_source_match_id' => ['prohibited'],
            'matches.*.player_2_source_result' => ['prohibited'],
            'matches.*.player_1_score' => ['prohibited'],
            'matches.*.player_2_score' => ['prohibited'],
            'matches.*.winner_id' => ['prohibited'],
            'matches.*.loser_id' => ['prohibited'],
            'matches.*.status' => ['prohibited'],
            'matches.*.venue_id' => ['prohibited'],
            'matches.*.table_number' => ['prohibited'],
            'matches.*.scheduled_at' => ['prohibited'],
            'matches.*.started_at' => ['prohibited'],
            'matches.*.finished_at' => ['prohibited'],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($this->isLeagueCompetition()) {
                return;
            }

            $matches = $this->input('matches');
            if (!is_array($matches)) {
                return;
            }

            $matchNumbers = collect($matches)
                ->pluck('match_number')
                ->filter(fn ($number) => filter_var($number, FILTER_VALIDATE_INT) !== false)
                ->map(fn ($number) => (int) $number);
            $roundByMatchNumber = collect($matches)
                ->filter(fn ($match) => is_array($match)
                    && filter_var($match['match_number'] ?? null, FILTER_VALIDATE_INT) !== false
                    && filter_var($match['round_number'] ?? null, FILTER_VALIDATE_INT) !== false)
                ->mapWithKeys(fn (array $match) => [(int) $match['match_number'] => (int) $match['round_number']]);
            $providedPlayers = [];

            foreach ($matches as $index => $match) {
                if (!is_array($match)) {
                    continue;
                }

                $player1 = $match['player_1_id'] ?? null;
                $player2 = $match['player_2_id'] ?? null;
                $isBye = filter_var($match['is_player_2_bye'] ?? false, FILTER_VALIDATE_BOOLEAN);

                if ($player1 === null && $player2 === null) {
                    $validator->errors()->add("matches.{$index}.player_1_id", 'Provide at least one player for each match.');
                }

                if ($isBye && ($player1 === null || $player2 !== null)) {
                    $validator->errors()->add("matches.{$index}.is_player_2_bye", 'A bye requires player_1_id and an empty player_2_id.');
                }

                foreach (['player_1_id' => $player1, 'player_2_id' => $player2] as $field => $playerId) {
                    if ($playerId === null || filter_var($playerId, FILTER_VALIDATE_INT) === false) {
                        continue;
                    }

                    $playerId = (int) $playerId;
                    if (isset($providedPlayers[$playerId])) {
                        $validator->errors()->add("matches.{$index}.{$field}", 'A player may appear only once in the generated matches.');
                    } else {
                        $providedPlayers[$playerId] = true;
                    }
                }

                $opponentMatchNumber = $match['winner_plays_against_winner_of_match_number'] ?? null;
                if ($opponentMatchNumber !== null
                    && filter_var($opponentMatchNumber, FILTER_VALIDATE_INT) !== false
                    && ((int) $opponentMatchNumber === (int) ($match['match_number'] ?? 0)
                        || !$matchNumbers->contains((int) $opponentMatchNumber))) {
                    $validator->errors()->add(
                        "matches.{$index}.winner_plays_against_winner_of_match_number",
                        'The referenced match number must identify a different match in this request.',
                    );
                }

                $winnerNextMatchNumber = $match['winner_next_match_number'] ?? null;
                if ($winnerNextMatchNumber !== null
                    && filter_var($winnerNextMatchNumber, FILTER_VALIDATE_INT) !== false
                    && (int) $winnerNextMatchNumber === (int) ($match['match_number'] ?? 0)) {
                    $validator->errors()->add(
                        "matches.{$index}.winner_next_match_number",
                        'A match winner must advance to a different match number.',
                    );
                }

                $loserNextMatchNumber = $match['loser_next_match_number'] ?? null;
                if ($loserNextMatchNumber !== null
                    && filter_var($loserNextMatchNumber, FILTER_VALIDATE_INT) !== false
                    && (int) $loserNextMatchNumber === (int) ($match['match_number'] ?? 0)) {
                    $validator->errors()->add(
                        "matches.{$index}.loser_next_match_number",
                        'A match loser must advance to a different match number.',
                    );
                }
                if ($winnerNextMatchNumber !== null
                    && filter_var($winnerNextMatchNumber, FILTER_VALIDATE_INT) !== false
                    && $roundByMatchNumber->has((int) $winnerNextMatchNumber)
                    && filter_var($match['round_number'] ?? null, FILTER_VALIDATE_INT) !== false
                    && $roundByMatchNumber->get((int) $winnerNextMatchNumber) !== (int) $match['round_number'] + 1) {
                    $validator->errors()->add(
                        "matches.{$index}.winner_next_match_number",
                        'When the next match is included in this request, it must be in the following round.',
                    );
                }
            }

        }];
    }

    private function isLeagueCompetition(): bool
    {
        if (!$this->input('competition_id')) {
            return false;
        }

        return Competition::query()
            ->whereKey($this->input('competition_id'))
            ->where('type', 'league')
            ->exists();
    }
}
