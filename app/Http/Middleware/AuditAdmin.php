<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/**
 * Records every successful non-GET request under /admin/data into audit_logs.
 * Runs after auth+role so $request->user() is the acting admin.
 */
class AuditAdmin
{
    private const HIDDEN = ['password', 'password_confirmation', 'setup_code', 'setup_pin', 'current_password', 'new_password', 'pin'];

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if ($request->isMethod('GET') || $response->getStatusCode() >= 400) {
            return $response;
        }

        $input = $request->except(self::HIDDEN);
        // Drop file uploads and huge blobs from the detail.
        $input = array_filter($input, fn ($v) => ! $v instanceof \Illuminate\Http\UploadedFile);
        $detail = $input ? mb_substr(json_encode($input, JSON_UNESCAPED_UNICODE), 0, 1800) : null;

        try {
            DB::table('audit_logs')->insert([
                'user_id' => $request->user()?->id,
                'action' => $request->route()?->getName() ?? $request->path(),
                'detail' => $detail,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        } catch (\Throwable $e) {
            // auditing must never break the request
        }

        return $response;
    }
}
