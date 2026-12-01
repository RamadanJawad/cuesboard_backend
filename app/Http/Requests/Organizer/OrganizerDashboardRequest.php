<?php

namespace App\Http\Requests\Organizer;

use Illuminate\Foundation\Http\FormRequest;

class OrganizerDashboardRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return (bool) $user?->is_organizer && $user->organizer()->exists();
    }

    public function rules(): array
    {
        return [];
    }
}
