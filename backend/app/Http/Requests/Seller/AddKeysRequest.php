<?php

namespace App\Http\Requests\Seller;

use App\Services\KeyUpload;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class AddKeysRequest extends FormRequest
{
    public function rules(): array
    {
        return ['keys' => ['required', 'string', 'max:60000']]; // one code per line
    }

    /** Checks that need the parsed value run after the rules above. */
    public function after(): array
    {
        return [function (Validator $validator) {
            $lines = array_filter(preg_split('/\R/', (string) $this->input('keys')), fn ($l) => trim($l) !== '');
            if (count($lines) > KeyUpload::MAX_KEYS) {
                $validator->errors()->add('keys', 'At most '.KeyUpload::MAX_KEYS.' keys per upload.');
            }
        }];
    }
}
