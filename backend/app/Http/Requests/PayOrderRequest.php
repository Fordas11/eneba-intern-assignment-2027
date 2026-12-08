<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class PayOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        // Simulated payment: the client says how the "payment provider" answered.
        return ['outcome' => ['required', 'in:success,fail']];
    }
}
