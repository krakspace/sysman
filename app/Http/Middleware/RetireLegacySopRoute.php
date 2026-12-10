<?php

namespace App\Http\Middleware;

use App\Services\Sop\SopQueries;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Symfony\Component\HttpFoundation\Response;

class RetireLegacySopRoute
{
    /** @param  Closure(Request): Response  $next */
    public function handle(Request $request, Closure $next, ?string $replacement = null): Response
    {
        if (! SopQueries::usesSimsop()) {
            return $next($request);
        }

        if ($replacement !== null && ! $request->expectsJson()) {
            return to_route($replacement, Arr::only($request->query(), ['q', 'organization']));
        }

        abort(410, 'Endpoint SOP lama sudah tidak tersedia di SIMSOP.');
    }
}
