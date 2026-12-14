<?php

namespace App\Http\Requests\Settings;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class ProfileUpdateRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],

            // Whether another account uses the address is not said here: see App\Support\Account\EmailChange.
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255'],

            'current_password' => $this->input('email') === $this->user()->email ? ['exclude'] : ['required', 'current_password'],
        ];
    }
}
