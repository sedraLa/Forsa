<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UploadCvRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'cv' => ['required', 'file', 'mimes:pdf', 'max:5120'],
        ];
    }

    public function messages(): array
    {
        return [
            'cv.required' => 'ملف السيرة الذاتية مطلوب.',
            'cv.file'     => 'يجب أن يكون الملف ملفاً صالحاً.',
            'cv.mimes'    => 'يجب أن يكون الملف بصيغة PDF فقط.',
            'cv.max'      => 'حجم الملف يجب أن لا يتجاوز 5 ميجابايت.',
        ];
    }
}
