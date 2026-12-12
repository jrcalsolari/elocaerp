<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
use Symfony\Component\HttpFoundation\Response;

/**
 * Multi-tenant com vários hosts no mesmo CloudFront: URL/asset/Vite usam o host da requisição,
 * não o APP_URL/ASSET_URL do deploy (apex), evitando CORS ao carregar /build em subdomínios.
 */
class ForceRequestRootUrl
{
    public function handle(Request $request, Closure $next): Response
    {
        URL::forceRootUrl($request->getSchemeAndHttpHost());

        return $next($request);
    }
}
