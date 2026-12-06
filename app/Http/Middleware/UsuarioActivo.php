<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Si un administrador desactiva una cuenta mientras esa persona tiene la sesión abierta, en su siguiente solicitud
 * se le cierra la sesión (TC-023). Sin esto, "inactivo" solo impedía volver a iniciar sesión.
 */
class UsuarioActivo
{
    public function handle(Request $request, Closure $next): Response
    {
        $usuario = Auth::user();

        if ($usuario && $usuario->estado !== 'activo') {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            if ($request->expectsJson()) {
                return response()->json(['mensaje' => 'Tu cuenta fue desactivada. Contacta a un administrador.'], 401);
            }

            return redirect('/login')->withErrors(['email' => 'Su cuenta fue desactivada. Contacte a un administrador.']);
        }

        return $next($request);
    }
}
