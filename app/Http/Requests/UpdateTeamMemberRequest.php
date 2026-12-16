<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateTeamMemberRequest extends FormRequest
{
    public function authorize(): bool
    {
        return auth()->check() && auth()->user()->role === 'superadmin';
    }

    public function rules(): array
    {
        $id = $this->route('id');

        return [
            'name' => 'required|string|max:255',
            'email' => 'required|string|email|max:255|unique:users,email,' . $id,
            'cargo' => 'required|string|max:255',
            'role' => 'required|in:superadmin,admin,empleado',
            'clickup_id' => 'nullable|string|max:100',
            'departamento' => 'nullable|string|max:100',
            'password' => 'nullable|string|min:8|confirmed',
        ];
    }

    public function messages(): array
    {
        return [
            'name.required' => 'El nombre completo es obligatorio.',
            'email.required' => 'El correo electrónico corporativo es obligatorio.',
            'email.unique' => 'Este correo electrónico ya pertenece a otro colaborador.',
            'cargo.required' => 'El cargo es obligatorio.',
            'role.required' => 'El rol es obligatorio.',
            'password.min' => 'La contraseña debe contener al menos 8 caracteres.',
            'password.confirmed' => 'La confirmación de contraseña no coincide.',
        ];
    }
}
