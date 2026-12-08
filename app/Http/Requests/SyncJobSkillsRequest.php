<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class SyncJobSkillsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'skills'   => ['present', 'array'],
            'skills.*' => ['integer', 'distinct', 'exists:skills,id'],
        ];
    }

    public function messages(): array
    {
        return [
            'skills.required'    => 'حقل المهارات مطلوب.',
            'skills.present'     => 'يجب إرسال حقل المهارات.',
            'skills.array'       => 'يجب أن تكون المهارات مصفوفة.',
            'skills.*.integer'   => 'كل معرف مهارة يجب أن يكون رقماً صحيحاً.',
            'skills.*.distinct'  => 'لا يمكن تكرار المهارة في الطلب.',
            'skills.*.exists'    => 'إحدى المهارات المحددة غير موجودة.',
        ];
    }
}
