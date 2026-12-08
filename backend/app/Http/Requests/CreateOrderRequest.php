<?php

namespace App\Http\Requests;

use App\Models\Offer;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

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

    /**
     * Runs after the rules pass, before the controller calls Checkout::reserve(): a seller can't buy
     * from their own offer (it would fake sales and let them review themselves).
     */
    public function after(): array
    {
        return [function (Validator $validator) {
            $seller = $this->user()->seller;
            if ($seller === null || $validator->errors()->isNotEmpty()) {
                return;
            }
            $own = Offer::where('seller_id', $seller->id)->whereIn('id', array_column($this->input('items'), 'offer_id'))->pluck('id')->all();
            foreach ($this->input('items') as $i => $item) {
                if (in_array((int) $item['offer_id'], $own, true)) {
                    $validator->errors()->add("items.$i.offer_id", "You can't buy your own offer.");
                }
            }
        }];
    }
}
