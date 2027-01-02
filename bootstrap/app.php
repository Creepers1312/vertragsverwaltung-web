<?php

use App\Http\Middleware\GeraetPruefen;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\HaushaltSetzen;
use App\Http\Middleware\NurVerwalter;
use App\Http\Middleware\Sicherheitskopf;
use App\Http\Middleware\SpracheSetzen;
use App\Support\Protokoll;
use App\Support\Sprache;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->append(Sicherheitskopf::class);
        $middleware->web(append: [SpracheSetzen::class, HandleInertiaRequests::class]);
        $middleware->alias(['geraet' => GeraetPruefen::class, 'haushalt' => HaushaltSetzen::class, 'verwalter' => NurVerwalter::class]);
        $middleware->redirectGuestsTo('/anmelden');
        $middleware->redirectUsersTo('/');
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Nach einer falschen Eingabe nicht in der Sitzung ablegen
        $exceptions->dontFlash(['aktuell', 'passwort', 'schluessel']);
        // Zusätzlich zum Protokoll auf dem Server
        $exceptions->report(function (Throwable $e): void {
            Protokoll::fehler($e);
        });
        $exceptions->respond(function (Response $antwort, Throwable $e, Request $request) {
            $code = $antwort->getStatusCode();
            // Nicht jeder Fehler entsteht erst hinter SpracheSetzen
            app()->setLocale(Sprache::fuer($request));

            if ($code === 419) {
                return back()->withErrors(['allgemein' => __('Die Seite war zu lange offen. Bitte noch einmal versuchen.')]);
            }
            if (in_array($code, [403, 404, 429, 500, 503]) && ! config('app.debug') && ! $request->is('up')) {
                return Inertia::render('Fehler', ['code' => $code, 'sprache' => app()->getLocale()])->toResponse($request)->setStatusCode($code);
            }

            return $antwort;
        });
    })->create();
