<?php

namespace App\Http\Middleware;

use App\Services\HxDemo;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Blocks every non-admin role while the admin has switched maintenance mode on.
 * Admins keep full access so they can switch it back off.
 */
class MaintenanceMode
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if ($user && $user->hasRole('admin')) {
            return $next($request);
        }

        $on = (string) (app(HxDemo::class)->settings()['maintenance_mode'] ?? '0') === '1';
        if (! $on) {
            return $next($request);
        }

        if ($request->expectsJson() || ! $request->isMethod('GET')) {
            return response()->json([
                'message' => 'HEXAGON is under maintenance. Please try again shortly.',
                'maintenance' => true,
            ], 503);
        }

        return response()->view('maintenance', [
            'business' => app(HxDemo::class)->business(),
        ], 503);
    }
}
