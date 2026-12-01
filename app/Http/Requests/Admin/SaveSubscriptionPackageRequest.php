<?php

namespace App\Http\Requests\Admin;

use App\Models\SubscriptionPackage;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaveSubscriptionPackageRequest extends FormRequest
{
    public function authorize(): bool
    {
        return in_array($this->user()?->type, ['admin', 'management'], true) && $this->user()?->status === 'ACTIVE';
    }

    public function rules(): array
    {
        $package = $this->route('package');
        $limitRules = static function (string $field, ?array $allowedValues = null) use ($package): array {
            $isLegacyUnconfigured = $package instanceof SubscriptionPackage
                && $package->{$field} === null;

            $rules = [
                $isLegacyUnconfigured ? 'nullable' : 'required',
                'integer',
            ];

            return $allowedValues === null
                ? [...$rules, 'min:1', 'max:4294967295']
                : [...$rules, Rule::in($allowedValues)];
        };

        return [
            'group_key' => ['required', Rule::in(array_keys(config('subscription_packages.groups', [])))],
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:65535'],
            'price' => ['required', 'numeric', 'min:0', 'max:9999999999.99', 'regex:/^\d{1,10}(?:\.\d{1,2})?$/'],
            'duration_unit' => ['required', Rule::in(array_keys(config('subscription_packages.duration_units', [])))],
            'duration_value' => ['required', 'integer', 'min:1', 'max:4294967295'],
            'number_of_competitions' => $limitRules('number_of_competitions'),
            'max_players_per_competition' => $limitRules(
                'max_players_per_competition',
                config('subscription_packages.max_players_per_competition_options', []),
            ),
            'allow_multiple_scoreboard_devices' => ['sometimes', 'boolean'],
            'is_set_score_after_match_completed' => ['sometimes', 'nullable', 'boolean'],
            'allow_use_customize_bracket_seed' => ['sometimes', 'nullable', 'boolean'],
            'is_trial' => ['required', 'boolean'],
            'is_active' => ['required', 'boolean'],
            'sort_order' => ['required', 'integer', 'min:0', 'max:4294967295'],
        ];
    }
}
