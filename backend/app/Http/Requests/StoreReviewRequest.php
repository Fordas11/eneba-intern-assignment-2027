<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreReviewRequest extends FormRequest
{
    /**
     * authorize() runs before the rules. Someone else's order is a 404 here (as everywhere for orders),
     * before validation, so an invalid body can't reveal that the order exists.
     */
    public function authorize(): bool
    {
        abort_unless($this->route('order')->user_id === $this->user()->id, 404);

        return true;
    }

    public function rules(): array
    {
        return [
            'rating' => ['required', 'integer', 'min:1', 'max:5'],
            'comment' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
