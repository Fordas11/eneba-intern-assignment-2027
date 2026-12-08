<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class RegisterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    // Runs before validation: emails are compared case-insensitively, so store them lowercase.
    protected function prepareForValidation(): void
    {
        if (is_string($this->email)) {
            $this->merge(['email' => strtolower(trim($this->email))]);
        }
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', 'min:8', 'max:200'],
            'account_type' => ['sometimes', 'in:buyer,seller'],
            // Unique, so nobody can open a store under the name of an existing seller.
            'store_name' => ['required_if:account_type,seller', 'nullable', 'string', 'min:2', 'max:60', 'unique:sellers,name'],
        ];
    }
}
