<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateSkillRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $skillId = $this->route('skill')?->id;

        return [
            'name' => ['required', 'string', 'max:100', "unique:skills,name,{$skillId}"],
        ];
    }

    public function messages(): array
    {
        return [
            'name.required' => 'اسم المهارة مطلوب.',
            'name.unique'   => 'هذه المهارة موجودة بالفعل.',
            'name.max'      => 'اسم المهارة يجب أن لا يتجاوز 100 حرف.',
        ];
    }
}
