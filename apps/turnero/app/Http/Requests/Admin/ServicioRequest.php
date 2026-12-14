<?php

namespace App\Http\Requests\Admin;

use App\Modules\Catalog\Enums\EstadoServicio;
use App\Modules\Catalog\Enums\NivelServicio;
use App\Modules\Catalog\Models\Servicio;
use App\Shared\Validation\UnicoConPapelera;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Formulario de servicio (F4-C01). Las reglas entre registros (padre válido, subservicios)
 * las aplica la acción GuardarServicio.
 */
class ServicioRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $servicio = $this->route('servicio');
        $id = $servicio instanceof Servicio ? $servicio->id : null;

        return [
            'nombre' => ['required', 'string', 'max:255'],
            'descripcion' => ['nullable', 'string', 'max:500'],
            'nivel' => ['required', Rule::enum(NivelServicio::class)],
            'servicio_padre_id' => ['nullable', 'required_if:nivel,subservicio', 'integer', Rule::exists('servicios', 'id')->withoutTrashed()],
            'estado' => ['required', Rule::enum(EstadoServicio::class)],
            // Letras, números y guion (el código admite guion: se separa por el último).
            'codigo' => ['nullable', 'string', 'max:10', 'regex:/^[A-Za-z0-9]+(-[A-Za-z0-9]+)*$/', new UnicoConPapelera('servicios', 'codigo', $id)],
            'orden' => ['nullable', 'integer', 'min:0', 'max:9999'],
            'ocultar_turno' => ['boolean'],
            'requiere_priorizacion' => ['boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'codigo.regex' => 'El código solo admite letras, números y guiones (p. ej. CP o LAB-2).',
            'servicio_padre_id.required_if' => 'Elija el servicio principal.',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'servicio_padre_id' => 'servicio principal',
            'ocultar_turno' => 'ocultar turnos',
            'requiere_priorizacion' => 'preguntar prioridad',
        ];
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('codigo'))) {
            $this->merge(['codigo' => strtoupper(trim($this->input('codigo')))]);
        }
    }
}
