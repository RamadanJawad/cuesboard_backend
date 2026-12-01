<?php

namespace App\Http\Requests\Registration;

use App\Models\Competition\Competition;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ChangePaymentMethodRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return ['payment_method' => ['required', 'string', Rule::in(Competition::PAYMENT_METHODS)]];
    }
}
