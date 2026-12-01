<?php

namespace App\Http\Requests\Matches;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StartCompetitionMatchRequest extends FormRequest
{
    public function authorize(): bool { return (bool) $this->user()?->is_organizer && $this->user()->organizer()->exists(); }
    public function rules(): array { return ['breaker_player_id' => ['required', 'integer', Rule::exists('players', 'id')]]; }
}
