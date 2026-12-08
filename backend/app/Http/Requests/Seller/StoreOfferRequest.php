<?php

namespace App\Http\Requests\Seller;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreOfferRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            // Sellers can only offer products that already exist; they can't create products.
            'product_id' => [
                'required', 'integer', 'exists:products,id',
                // offers has unique(product_id, seller_id): one offer per product per seller.
                Rule::unique('offers', 'product_id')->where('seller_id', $this->user()->seller->id),
            ],
            'price_cents' => ['required', 'integer', 'min:50', 'max:100000'], // €0.50 - €1000
        ];
    }

    public function messages(): array
    {
        return ['product_id.unique' => 'You already have an offer for this product. Change its price or add keys instead.'];
    }
}
