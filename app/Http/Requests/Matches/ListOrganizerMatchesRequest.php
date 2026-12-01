<?php

namespace App\Http\Requests\Matches;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ListOrganizerMatchesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->is_organizer
            && $this->user()->organizer()->exists();
    }

    public function rules(): array
    {
        return [
            'competition_id' => ['sometimes', 'integer', 'min:1', 'exists:competitions,id'],
            'competition_type' => ['sometimes', 'string', Rule::in(['tournament', 'league'])],
            'status' => ['sometimes', 'string', Rule::in(['waiting_for_players', 'ready', 'in_progress', 'completed'])],
            'round_type' => ['sometimes', 'string', Rule::in([
                'round_of_256', 'round_of_128', 'round_of_64', 'round_of_32', 'round_of_16',
                'quarter_final', 'semi_final', 'final', 'regular_round',
            ])],
            'venue_id' => ['sometimes', function (string $attribute, mixed $value, \Closure $fail): void {
                if ($value !== 'unassigned' && (filter_var($value, FILTER_VALIDATE_INT) === false || (int) $value < 1)) {
                    $fail('The venue id must be a positive Venue ID or the unassigned filter value.');
                }
            }],
            'schedule_state' => ['sometimes', 'string', Rule::in(['scheduled', 'unscheduled'])],
            'search' => ['sometimes', 'string', 'max:100'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:50'],
            'page' => ['sometimes', 'integer', 'min:1'],
        ];
    }
}
