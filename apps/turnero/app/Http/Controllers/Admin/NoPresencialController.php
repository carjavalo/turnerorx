<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Modules\NonPresencial\Gmail\ClienteGmail;
use App\Modules\NonPresencial\Models\GmailConexion;
use App\Modules\NonPresencial\Services\EstadoNoPresencial;
use App\Shared\Exceptions\BusinessRuleException;
use App\Shared\Features\Feature;
use App\Shared\Features\FeatureFlags;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

/**
 * Canal no presencial para el administrador: quién está fuera de la ventanilla, lo
 * registrado hoy y, con la bandera `gmail_inbox`, la conexión del buzón (F4-N02).
 */
final class NoPresencialController extends Controller
{
    public function __construct(private readonly ClienteGmail $gmail) {}

    public function index(EstadoNoPresencial $estado, FeatureFlags $features): Response
    {
        $conexion = GmailConexion::activa();

        return Inertia::render('Admin/NoPresencial/Index', [
            ...$estado->delDia(),
            'gmail' => $features->enabled(Feature::GmailInbox) ? [
                'configurado' => $this->gmail->configurado(),
                'email' => $conexion?->email,
                'actualizado' => $conexion?->updated_at->toIso8601String(),
            ] : null,
        ]);
    }

    /**
     * Lleva al administrador a Google para autorizar el buzón (solo lectura). El `state`
     * queda en la sesión para comprobar que la respuesta es de esta solicitud.
     */
    public function conectar(Request $request): SymfonyResponse
    {
        $estado = Str::random(40);
        $request->session()->put('gmail_oauth_state', $estado);

        try {
            return Inertia::location($this->gmail->urlAutorizacion($estado));
        } catch (BusinessRuleException $e) {
            Inertia::flash('error', $e->getMessage());

            return to_route('admin.no-presencial.index');
        }
    }

    public function callback(Request $request): RedirectResponse
    {
        $esperado = $request->session()->pull('gmail_oauth_state');

        if (! is_string($esperado) || ! hash_equals($esperado, (string) $request->query('state'))) {
            Inertia::flash('error', 'La respuesta de Google no corresponde a esta solicitud. Intente conectar otra vez.');
        } elseif ($request->filled('error') || ! $request->filled('code')) {
            Inertia::flash('error', 'Se canceló la autorización en Google.');
        } else {
            try {
                $conexion = $this->gmail->conectar((string) $request->query('code'), $request->user()?->getAuthIdentifier());
                Inertia::flash('exito', "Buzón {$conexion->email} conectado.");
            } catch (BusinessRuleException $e) {
                Inertia::flash('error', $e->getMessage());
            }
        }

        return to_route('admin.no-presencial.index');
    }

    public function desconectar(): RedirectResponse
    {
        $this->gmail->desconectar();
        Inertia::flash('exito', 'Buzón de Gmail desconectado.');

        return to_route('admin.no-presencial.index');
    }
}
