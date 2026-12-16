<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreTeamMemberRequest extends FormRequest
{
    public function authorize(): bool
    {
        return auth()->check() && auth()->user()->role === 'superadmin';
    }

    public function rules(): array
    {
        return [
            'name' => 'required|string|max:255',
            'email' => 'required|string|email|max:255|unique:users',
            'cargo' => 'required|string|max:255',
            'role' => 'required|in:superadmin,admin,empleado',
            'clickup_id' => 'nullable|string|max:100',
            'departamento' => 'nullable|string|max:100',
        ];
    }

    public function messages(): array
    {
        return [
            'name.required' => 'El nombre completo es obligatorio.',
            'email.required' => 'El correo electrónico corporativo es obligatorio.',
            'email.unique' => 'Este correo electrónico ya está registrado en el sistema.',
            'cargo.required' => 'El cargo técnico o posición es obligatorio.',
            'role.required' => 'El rol de acceso es obligatorio.',
        ];
    }
}
