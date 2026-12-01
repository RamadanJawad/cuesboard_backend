<?php

namespace App\Http\Requests\Matches;

use Illuminate\Foundation\Http\FormRequest;

class UpdateMatchUnitScoreRequest extends FormRequest
{
    public function authorize(): bool { return (bool) $this->user()?->is_organizer && $this->user()->organizer()->exists(); }
    public function rules(): array { return ['player_1_points' => ['required', 'integer', 'min:0'], 'player_2_points' => ['required', 'integer', 'min:0']]; }
}
