<?php

declare(strict_types=1);

namespace TresPontosTech\Leads\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use TresPontosTech\Leads\Support\LeadAttribution;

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
