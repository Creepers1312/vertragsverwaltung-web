<?php

namespace App\Http\Middleware;

use App\Models\Mitgliedschaft;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class NurVerwalter
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless(app(Mitgliedschaft::class)->istVerwalter(), 403);

        return $next($request);
    }
}
