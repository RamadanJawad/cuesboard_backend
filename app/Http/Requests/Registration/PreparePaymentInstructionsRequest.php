<?php

namespace App\Http\Requests\Registration;

use App\Models\Competition\Competition;
use App\Models\Registration\CompetitionRegistration;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class PreparePaymentInstructionsRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();
        if (!$user?->is_organizer) {
            return false;
        }

        $organizerId = $user->organizer()->value('id');
        return $organizerId !== null && CompetitionRegistration::query()
            ->whereKey($this->route('registration'))
            ->whereHas('competition', fn ($query) => $query->where('organizer_id', $organizerId))
            ->exists();
    }

    public function rules(): array
    {
        $registration = CompetitionRegistration::query()->find($this->route('registration'));
        $method = $registration?->payment_method
            ?? (preg_match('/[1-9]/', (string) ($registration?->entry_fee_amount ?? '0.00')) === 1 ? Competition::PAYMENT_METHOD_ONLINE_LINK : null);

        return [
            'payment_link' => [$method === Competition::PAYMENT_METHOD_ONLINE_LINK ? 'required' : 'prohibited', 'string', 'url', 'starts_with:https://', 'max:2048'],
            'bank_name' => [$method === Competition::PAYMENT_METHOD_BANK_TRANSFER ? 'nullable' : 'prohibited', 'string', 'max:160'],
            'account_holder' => [$method === Competition::PAYMENT_METHOD_BANK_TRANSFER ? 'nullable' : 'prohibited', 'string', 'max:160'],
            'account_number' => [$method === Competition::PAYMENT_METHOD_BANK_TRANSFER ? 'nullable' : 'prohibited', 'string', 'max:80'],
            'iban' => [$method === Competition::PAYMENT_METHOD_BANK_TRANSFER ? 'nullable' : 'prohibited', 'string', 'max:80'],
            'swift_code' => [$method === Competition::PAYMENT_METHOD_BANK_TRANSFER ? 'nullable' : 'prohibited', 'string', 'max:24'],
            'additional_instructions' => [$method === Competition::PAYMENT_METHOD_BANK_TRANSFER ? 'nullable' : 'prohibited', 'string', 'max:3000'],
            'cash_type' => [$method === Competition::PAYMENT_METHOD_CASH ? 'required' : 'prohibited', Rule::in(['physical_cash', 'wallet_transfer'])],
            'cash_instructions' => [$method === Competition::PAYMENT_METHOD_CASH ? 'required' : 'prohibited', 'string', 'max:3000'],
        ];
    }
}
