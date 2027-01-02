<?php

namespace App\Http\Middleware;

use App\Models\Mitgliedschaft;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'app';

    /** Daten, die jede Seite bekommt */
    public function share(Request $request): array
    {
        return [
            ...parent::share($request),
            'app' => ['name' => config('app.name')],
            'ich' => fn () => $request->user()?->only('id', 'name', 'email', 'darstellung'),
            'haushalt' => function () {
                if (! app()->bound(Mitgliedschaft::class)) {
                    return null;
                }
                $m = app(Mitgliedschaft::class);

                return ['name' => $m->mandant->name, 'verwalter' => $m->istVerwalter(), 'paperless' => (bool) $m->mandant->paperless_url];
            },
            'meldung' => fn () => $request->session()->get('meldung'),
            // Neue Nummer je Meldung, damit derselbe Text zweimal hintereinander auch zweimal erscheint
            'meldungNr' => fn () => $request->session()->has('meldung') ? Str::random(8) : null,
        ];
    }
}
