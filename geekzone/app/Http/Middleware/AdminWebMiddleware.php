<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use PHPOpenSourceSaver\JWTAuth\Facades\JWTAuth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Protege las páginas web /admin* validando el JWT de la cookie HttpOnly.
 * Sin sesión válida redirige al login; sin rol admin devuelve 403.
 */
class AdminWebMiddleware
{
    public function handle(Request $request, Closure $next): Response
    {
        $token = $request->cookie('jwt');

        try {
            $user = $token ? JWTAuth::setToken($token)->authenticate() : null;
        } catch (\Throwable $e) {
            $user = null;
        }

        if (!$user) {
            return redirect()->route('login');
        }

        abort_unless($user->role === 'admin', 403, 'Acceso denegado: se requiere rol de administrador.');

        return $next($request);
    }
}
