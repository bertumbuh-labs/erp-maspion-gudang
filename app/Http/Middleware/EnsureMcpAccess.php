<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Konektor Claude hanya untuk user aktif yang diberi permission `mcp.use` (docs 06 bagian 3).
 */
class EnsureMcpAccess
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user === null || ! $user->is_active || ! $user->can('mcp.use')) {
            return new JsonResponse([
                'message' => 'Akun ini tidak punya akses konektor Claude. Hubungi administrator ERP.',
            ], 403);
        }

        return $next($request);
    }
}
