<?php

namespace App\Http\Middleware;

use App\Support\Sprache;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SpracheSetzen
{
    public function handle(Request $request, Closure $next): Response
    {
        app()->setLocale(Sprache::fuer($request));

        return $next($request);
    }
}
