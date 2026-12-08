<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * A Form Request validates input before the controller runs. If a rule fails, Laravel
 * answers 422 with the error list and the controller is never called.
 */
class ListProductsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // the catalog is public
    }

    public function rules(): array
    {
        return [
            'q' => ['nullable', 'string', 'max:100'],
            // Comma-separated lists, e.g. platform=Steam,Xbox
            'platform' => ['nullable', 'string', 'max:200'],
            'region' => ['nullable', 'string', 'max:200'],
            // Prices are in cents, like everywhere else in the API.
            'min_price' => ['nullable', 'integer', 'min:0'],
            'max_price' => ['nullable', 'integer', 'min:0'],
            // relevance = best search match first; it is the default when q is given.
            'sort' => ['nullable', 'in:relevance,newest,price_asc,price_desc,bestselling,discount'],
            'page' => ['nullable', 'integer', 'min:1'],
        ];
    }
}
