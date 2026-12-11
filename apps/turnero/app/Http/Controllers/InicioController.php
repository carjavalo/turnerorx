<?php

namespace App\Http\Controllers;

use App\Modules\Auth\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Lleva a cada usuario a la entrada de su rol.
 */
final class InicioController extends Controller
{
    public function __invoke(Request $request): RedirectResponse
    {
        $user = $request->user();

        abort_unless($user instanceof User, 401);

        return $user->esAdministrador()
            ? redirect()->route('admin.inicio')
            : redirect()->route('asesor.inicio');
    }
}
