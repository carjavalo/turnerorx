<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Modules\Support\Enums\EstadoSolicitud;
use App\Modules\Support\Enums\PrioridadSolicitud;
use App\Modules\Support\Enums\TipoSolicitud;
use App\Modules\Support\Models\SolicitudSoporte;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Soporte (F4-A03): el formulario del heredado (`SoporteController`), ahora guardado en la
 * base con estado y respuesta, para que el equipo técnico le haga seguimiento.
 */
final class SoporteController extends Controller
{
    public function index(): Response
    {
        $solicitudes = SolicitudSoporte::query()->with('autor')->latest()->latest('id')->limit(200)->get();

        return Inertia::render('Admin/Soporte/Index', [
            'solicitudes' => $solicitudes->map(fn (SolicitudSoporte $s) => [
                'id' => $s->id,
                'tipo' => $s->tipo->value,
                'prioridad' => $s->prioridad->value,
                'asunto' => $s->asunto,
                'descripcion' => $s->descripcion,
                'pasos_reproducir' => $s->pasos_reproducir,
                'comportamiento_esperado' => $s->comportamiento_esperado,
                'estado' => $s->estado->value,
                'respuesta' => $s->respuesta,
                'autor' => $s->autor?->nombre_completo,
                'creada' => $s->created_at->toIso8601String(),
                'resuelta_en' => $s->resuelta_en?->toIso8601String(),
            ])->all(),
            'abiertas' => SolicitudSoporte::query()->where('estado', '!=', EstadoSolicitud::Resuelta->value)->count(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $datos = $request->validate([
            'tipo' => ['required', Rule::enum(TipoSolicitud::class)],
            'prioridad' => ['required', Rule::enum(PrioridadSolicitud::class)],
            'asunto' => ['required', 'string', 'max:255'],
            'descripcion' => ['required', 'string', 'max:2000'],
            'pasos_reproducir' => ['nullable', 'string', 'max:1000'],
            'comportamiento_esperado' => ['nullable', 'string', 'max:1000'],
        ]);

        $solicitud = SolicitudSoporte::query()->create([
            ...$datos,
            'user_id' => $request->user()?->getAuthIdentifier(),
            'estado' => EstadoSolicitud::Abierta,
            'ip' => $request->ip(),
            'user_agent' => Str::limit((string) $request->userAgent(), 250, ''),
        ]);
        Inertia::flash('exito', "Solicitud n.º {$solicitud->id} registrada.");

        return back();
    }

    public function update(Request $request, SolicitudSoporte $solicitud): RedirectResponse
    {
        $datos = $request->validate([
            'estado' => ['required', Rule::enum(EstadoSolicitud::class)],
            'respuesta' => ['nullable', 'string', 'max:2000'],
        ]);
        $estado = EstadoSolicitud::from($datos['estado']);

        $solicitud->update([
            'estado' => $estado,
            'respuesta' => $datos['respuesta'] ?? null,
            // Conserva la fecha si ya estaba resuelta y solo se corrige la respuesta.
            'resuelta_en' => $estado === EstadoSolicitud::Resuelta ? ($solicitud->resuelta_en ?? Carbon::now()) : null,
        ]);
        Inertia::flash('exito', "Solicitud n.º {$solicitud->id} actualizada.");

        return back();
    }
}
