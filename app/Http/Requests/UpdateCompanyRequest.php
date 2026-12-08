<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateCompanyRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name'        => ['sometimes', 'required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:2000'],
            'website'     => ['nullable', 'url', 'max:255'],
            'city'        => ['sometimes', 'required', 'string', 'max:100'],
        ];
    }

    public function messages(): array
    {
        return [
            'name.required'  => 'اسم الشركة مطلوب.',
            'name.max'       => 'اسم الشركة يجب أن لا يتجاوز 255 حرفاً.',
            'website.url'    => 'رابط الموقع الإلكتروني غير صالح.',
            'city.required'  => 'المدينة مطلوبة.',
        ];
    }
}
