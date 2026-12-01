<?php

namespace App\Http\Requests\Registration;

use App\Models\Competition\Competition;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class JoinCompetitionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $notes = $this->input('notes');

        if (is_string($notes)) {
            $notes = trim($notes);
            $this->merge(['notes' => $notes === '' ? null : $notes]);
        }
    }

    public function rules(): array
    {
        return [
            'notes' => ['sometimes', 'nullable', 'string', 'max:300'],
            'payment_method' => ['sometimes', 'nullable', 'string', Rule::in(Competition::PAYMENT_METHODS)],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            $competition = Competition::query()->find($this->route('competition'));
            if (!$competition || preg_match('/[1-9]/', (string) ($competition->entry_fee ?? '0.00')) !== 1) {
                return;
            }

            $method = $this->input('payment_method');
            if ($method === null && $competition->accepted_payment_methods === null) {
                return; // Existing paid competitions keep the legacy payment-link client contract.
            }
            if ($method === null) {
                $validator->errors()->add('payment_method', 'Choose an enabled payment method.');
            } elseif (!in_array($method, $competition->enabledPaymentMethods(), true)) {
                $validator->errors()->add('payment_method', 'The selected payment method is not enabled for this competition.');
            }
        }];
    }
}
