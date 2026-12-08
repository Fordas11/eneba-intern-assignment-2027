<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class CreateOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // auth:sanctum already guarantees a signed-in user
    }

    public function rules(): array
    {
        return [
            'items' => ['required', 'array', 'min:1', 'max:20'],
            // "items.*.x" validates field x of every element. `distinct`: the same offer only once per order.
            'items.*.offer_id' => ['required', 'integer', 'distinct', 'exists:offers,id'],
            'items.*.qty' => ['required', 'integer', 'min:1', 'max:10'],
        ];
    }
}
