<?php

namespace App\Http\Middleware;

use App\Enums\UserRole;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Punto único de control de acceso por rol.
 *
 * - admin: acceso total.
 * - equipo: lectura + creación/edición de salidas y guardado de actas.
 * - miembro: solo lectura (más la gestión de su propia cuenta/sesión).
 *
 * Cualquier escritura no contemplada se rechaza con 403.
 */
class EnforceRolePermissions
{
    /**
     * Rutas de escritura permitidas para cualquier usuario autenticado
     * (gestión de su propia sesión/cuenta).
     */
    protected array $anyUserWritePaths = [
        'logout',
        'password',
        'confirm-password',
        'email/verification-notification',
        'profile',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        // Sin sesión autenticada: lo gestiona el middleware 'auth' de cada ruta.
        if (! $user) {
            return $next($request);
        }

        // El admin puede todo.
        if ($user->role === UserRole::Admin) {
            return $next($request);
        }

        // Las lecturas quedan abiertas para usuarios autenticados.
        if (in_array($request->method(), ['GET', 'HEAD', 'OPTIONS'], true)) {
            return $next($request);
        }

        $path = trim($request->path(), '/');

        if (in_array($path, $this->anyUserWritePaths, true)) {
            return $next($request);
        }

        if ($user->role === UserRole::Equipo && $this->equipoMayWrite($request, $path)) {
            return $next($request);
        }

        abort(403, 'No autorizado.');
    }

    /**
     * Escrituras permitidas al rol 'equipo'.
     */
    protected function equipoMayWrite(Request $request, string $path): bool
    {
        $method = $request->method();

        // Crear salida (store).
        if ($method === 'POST' && preg_match('#^proyectos/[^/]+/salidas$#', $path) === 1) {
            return true;
        }

        // Editar/actualizar salida existente (id numérico).
        if (in_array($method, ['PUT', 'PATCH'], true)
            && preg_match('#^proyectos/[^/]+/salidas/\d+$#', $path) === 1) {
            return true;
        }

        // Guardar acta.
        if ($method === 'POST' && preg_match('#^proyectos/[^/]+/actas$#', $path) === 1) {
            return true;
        }

        // Desvincular un acta de una salida sin borrarla.
        if ($method === 'PATCH' && preg_match('#^proyectos/[^/]+/actas/\d+/desvincular$#', $path) === 1) {
            return true;
        }

        return false;
    }
}
