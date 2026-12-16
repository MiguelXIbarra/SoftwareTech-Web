<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateProjectRequest extends FormRequest
{
    public function authorize(): bool
    {
        return auth()->check() && in_array(auth()->user()->role, ['superadmin', 'admin']);
    }

    public function rules(): array
    {
        return [
            'titulo' => 'required|string|max:255',
            'servicio' => 'required|string|max:255',
            'user_id' => 'required|exists:users,id',
            'monto' => 'required|numeric|min:0',
            'moneda' => 'required|string|in:MXN,USD',
            'estado' => 'required|string|in:Prospecto,En Desarrollo,En Pruebas,Finalizado',
            'progreso' => 'required|numeric|min:0|max:100',
            'fecha_inicio' => 'nullable|date',
            'fecha_fin' => 'nullable|date',
            'developer_id' => 'nullable|exists:users,id',
            'descripcion' => 'nullable|string',
        ];
    }

    public function messages(): array
    {
        return [
            'titulo.required' => 'El título del proyecto es obligatorio.',
            'servicio.required' => 'Debe seleccionar un servicio empresarial.',
            'user_id.required' => 'Debe asignar un cliente corporativo.',
            'user_id.exists' => 'El cliente seleccionado no existe.',
            'monto.required' => 'El monto del contrato es obligatorio.',
            'monto.numeric' => 'El monto debe ser numérico.',
            'moneda.required' => 'Debe especificar la divisa.',
            'estado.required' => 'El estado operativo es obligatorio.',
            'progreso.required' => 'El porcentaje de progreso es obligatorio.',
            'progreso.numeric' => 'El progreso debe ser un valor entre 0 y 100.',
        ];
    }
}
