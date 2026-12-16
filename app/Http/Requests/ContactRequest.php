<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class ContactRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'empresa' => 'nullable|string|max:255',
            'email' => 'required|email|max:255',
            'asunto' => 'nullable|string|max:255',
            'mensaje' => 'required|string|max:5000',
        ];
    }

    public function messages(): array
    {
        return [
            'email.required' => 'El correo electrónico corporativo es obligatorio.',
            'email.email' => 'Por favor ingrese un correo válido.',
            'mensaje.required' => 'Por favor describa los requerimientos de su proyecto.',
        ];
    }
}
