<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class LocalAssistantApi
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless(config('payroll.assistant_api') === true && app()->environment('local', 'testing')
            && ! ($_SERVER['FLEXY_VERCEL_ENTRYPOINT'] ?? false) && ! getenv('VERCEL'), 404);

        return $next($request);
    }
}
