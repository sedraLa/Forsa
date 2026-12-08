<?php

namespace App\Http\Requests;

use App\Enums\EmploymentType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Enum;

class PublicJobFilterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'search'          => ['nullable', 'string', 'max:255'],
            'city'            => ['nullable', 'string', 'max:100'],
            'employment_type' => ['nullable', new Enum(EmploymentType::class)],
            'salary_min'      => ['nullable', 'integer', 'min:0'],
            'salary_max'      => ['nullable', 'integer', 'min:0'],
            'skills'          => ['nullable', 'array'],
            'skills.*'        => ['integer', 'exists:skills,id'],
        ];
    }

    public function messages(): array
    {
        return [
            'employment_type.Illuminate\Validation\Rules\Enum' => 'نوع التوظيف غير صالح.',
            'salary_min.min'    => 'الحد الأدنى للراتب يجب أن يكون صفراً أو أكثر.',
            'salary_max.min'    => 'الحد الأقصى للراتب يجب أن يكون صفراً أو أكثر.',
            'skills.*.exists'   => 'إحدى المهارات المحددة غير موجودة.',
        ];
    }
}
