<?php

namespace App\Http\Requests\Seller;

use Illuminate\Foundation\Http\FormRequest;

class UpdateOfferRequest extends FormRequest
{
    public function rules(): array
    {
        return ['price_cents' => ['required', 'integer', 'min:50', 'max:100000']];
    }
}
