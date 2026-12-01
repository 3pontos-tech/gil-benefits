<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Support\Leads\LeadAttribution;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Persiste na sessão, por primeiro toque, os parâmetros de campanha da entrada no site.
 * A regra e a allowlist estão em LeadAttribution.
 */
class CaptureLeadAttribution
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->isMethod('GET') && $request->hasSession() && ! $request->session()->has(LeadAttribution::SESSION_KEY)) {
            $attribution = LeadAttribution::fromQuery($request);

            if ($attribution !== []) {
                $request->session()->put(LeadAttribution::SESSION_KEY, $attribution);
            }
        }

        return $next($request);
    }
}
