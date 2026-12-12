<?php

namespace App\Http\Middleware;

use App\Support\Organization\LocationAccess;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class BindLocationAccess
{
    public function handle(Request $request, Closure $next): Response
    {
        app()->instance(LocationAccess::class, LocationAccess::resolveForAuthenticatedUser());

        return $next($request);
    }
}
