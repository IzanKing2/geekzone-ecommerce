<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use PHPOpenSourceSaver\JWTAuth\Exceptions\JWTException;
use PHPOpenSourceSaver\JWTAuth\Exceptions\TokenExpiredException;
use PHPOpenSourceSaver\JWTAuth\Exceptions\TokenInvalidException;
use PHPOpenSourceSaver\JWTAuth\Facades\JWTAuth;
use Symfony\Component\HttpFoundation\Response;

class JwtMiddleware
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        try {
            // Verificamos si el token es válido
            $user = JWTAuth::parseToken()->authenticate();

            if (!$user) {
                return response()->json([
                'success' => false,
                'message' => 'Usuario no encontrado',
                'data' => null,
                'errors' => null,
            ], 404);
            }
        } catch (TokenExpiredException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Token expirado',
                'data' => null,
                'errors' => null,
            ], 401);
        } catch (TokenInvalidException|JWTException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Token no encontrado',
                'data' => null,
                'errors' => null,
            ], 401);
        }

        return $next($request);
    }
}
