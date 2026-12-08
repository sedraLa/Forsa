<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateCandidateProfileRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'phone' => ['nullable', 'string', 'max:20'],
            'city'  => ['nullable', 'string', 'max:100'],
            'bio'   => ['nullable', 'string', 'max:1000'],
        ];
    }

    public function messages(): array
    {
        return [
            'phone.max' => 'رقم الهاتف يجب أن لا يتجاوز 20 حرفاً.',
            'city.max'  => 'المدينة يجب أن لا تتجاوز 100 حرف.',
            'bio.max'   => 'النبذة الشخصية يجب أن لا تتجاوز 1000 حرف.',
        ];
    }
}
