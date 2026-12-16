<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreProjectRequest extends FormRequest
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
            'fecha_fin' => 'required|date',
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
            'user_id.exists' => 'El cliente seleccionado no existe en el sistema.',
            'monto.required' => 'El monto del contrato es obligatorio.',
            'monto.numeric' => 'El monto debe ser un valor numérico.',
            'moneda.required' => 'Debe especificar la divisa (MXN o USD).',
            'fecha_fin.required' => 'La fecha estimada de entrega es obligatoria.',
            'fecha_fin.date' => 'La fecha de entrega debe tener un formato válido.',
            'developer_id.exists' => 'El líder técnico seleccionado no es válido.',
        ];
    }
}
