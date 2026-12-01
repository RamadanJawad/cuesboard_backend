<?php

namespace App\Rules;

use App\Support\CompetitionPlayerName;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class ValidCompetitionPlayerName implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $name = CompetitionPlayerName::normalize($value);

        if ($name === null) {
            $fail('The :attribute may not contain control characters and must be valid Unicode text.');
            return;
        }

        if ($name === '') {
            $fail('The :attribute field must not be blank.');
            return;
        }

        if (mb_strlen($name) > 255) {
            $fail('The :attribute may not be greater than 255 characters.');
        }
    }
}
