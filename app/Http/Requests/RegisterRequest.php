<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class RegisterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name'     => ['required', 'string', 'max:255'],
            'email'    => ['required', 'string', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ];
    }

    public function messages(): array
    {
        return [
            'name.required'          => 'الاسم مطلوب.',
            'name.max'               => 'الاسم يجب أن لا يتجاوز 255 حرفاً.',
            'email.required'         => 'البريد الإلكتروني مطلوب.',
            'email.email'            => 'البريد الإلكتروني غير صالح.',
            'email.unique'           => 'البريد الإلكتروني مستخدم من قبل.',
            'password.required'      => 'كلمة المرور مطلوبة.',
            'password.min'           => 'كلمة المرور يجب أن تكون 8 أحرف على الأقل.',
            'password.confirmed'     => 'تأكيد كلمة المرور غير متطابق.',
        ];
    }
}
