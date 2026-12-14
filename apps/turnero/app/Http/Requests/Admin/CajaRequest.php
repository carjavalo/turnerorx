<?php

namespace App\Http\Requests\Admin;

use App\Modules\Catalog\Enums\EstadoCaja;
use App\Modules\Catalog\Models\Caja;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CajaRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $caja = $this->route('caja');

        return [
            'nombre' => ['required', 'string', 'max:255'],
            'descripcion' => ['nullable', 'string', 'max:500'],
            'ubicacion' => ['nullable', 'string', 'max:255'],
            'numero_caja' => ['required', 'integer', 'min:1', 'max:999', Rule::unique('cajas', 'numero_caja')->ignore($caja instanceof Caja ? $caja->id : null)],
            'estado' => ['required', Rule::enum(EstadoCaja::class)],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['numero_caja' => 'número', 'ubicacion' => 'ubicación', 'descripcion' => 'descripción'];
    }
}
