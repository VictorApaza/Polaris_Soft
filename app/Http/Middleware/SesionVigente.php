<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Si cambia la contraseña de una cuenta, sus OTRAS sesiones abiertas se cierran (TC-012).
 *
 * Guarda en la sesión quién es el usuario y la huella de su contraseña. Solo cierra la sesión cuando es el MISMO
 * usuario y la huella ya no coincide. Si la sesión pasa a otro usuario, simplemente se vuelve a registrar
 * (así no molesta a las pruebas automáticas que cambian de usuario con actingAs()).
 */
class SesionVigente
{
    public const CLAVE = 'sciem_credencial';

    public function handle(Request $request, Closure $next): Response
    {
        $usuario = Auth::user();

        if ($usuario && $request->hasSession()) {
            $actual = self::huella($usuario);
            $guardada = $request->session()->get(self::CLAVE);

            if (! is_array($guardada) || ($guardada['id'] ?? null) !== $actual['id']) {
                $request->session()->put(self::CLAVE, $actual);
            } elseif (! hash_equals((string) $guardada['hash'], $actual['hash'])) {
                Auth::logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();

                if ($request->expectsJson()) {
                    return response()->json(['mensaje' => 'La contraseña de tu cuenta cambió: inicia sesión de nuevo.'], 401);
                }

                return redirect('/login')->withErrors(['email' => 'La contraseña de su cuenta cambió. Inicie sesión de nuevo.']);
            }
        }

        return $next($request);
    }

    /** @return array{id: int|string, hash: string} */
    public static function huella(User $usuario): array
    {
        return ['id' => $usuario->getAuthIdentifier(), 'hash' => hash('sha256', (string) $usuario->getAuthPassword())];
    }
}
