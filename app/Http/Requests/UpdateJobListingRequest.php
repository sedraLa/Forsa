<?php

namespace App\Http\Requests;

use App\Enums\EmploymentType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Enum;

class UpdateJobListingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'title'                => ['sometimes', 'required', 'string', 'max:255'],
            'description'          => ['sometimes', 'required', 'string'],
            'city'                 => ['sometimes', 'required', 'string', 'max:100'],
            'salary_min'           => ['nullable', 'integer', 'min:0'],
            'salary_max'           => ['nullable', 'integer', 'min:0', 'gte:salary_min'],
            'currency'             => ['nullable', 'string', 'max:10'],
            'employment_type'      => ['sometimes', 'required', new Enum(EmploymentType::class)],
            'application_deadline' => ['nullable', 'date'],
        ];
    }

    public function messages(): array
    {
        return [
            'title.required'           => 'عنوان الوظيفة مطلوب.',
            'description.required'     => 'وصف الوظيفة مطلوب.',
            'city.required'            => 'المدينة مطلوبة.',
            'salary_max.gte'           => 'الحد الأقصى للراتب يجب أن يكون أكبر من أو يساوي الحد الأدنى.',
            'employment_type.Illuminate\Validation\Rules\Enum' => 'نوع التوظيف غير صالح.',
            'application_deadline.date' => 'تاريخ انتهاء التقديم غير صالح.',
        ];
    }
}
