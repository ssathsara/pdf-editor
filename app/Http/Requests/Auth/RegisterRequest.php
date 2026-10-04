<?php

namespace App\Http\Requests\Auth;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Password;

class RegisterRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'string', 'email:rfc', 'max:190', 'unique:users,email'],
            'password' => ['required', 'confirmed', Password::defaults()],
            'account_type' => ['sometimes', 'in:personal,business'],
            'organization_name' => ['nullable', 'required_if:account_type,business', 'string', 'max:120'],
            'locale' => ['sometimes', 'string', 'in:'.implode(',', config('app.supported_locales'))],
        ];
    }
}
