<?php

namespace App\Http\Controllers;

use App\Enums\Bereich;
use App\Support\Geraete;
use App\Support\Protokoll;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Jede Person sieht und entfernt nur ihre eigenen Geräte */
class GeraetController extends Controller
{
    public function abmelden(Request $request, int $geraet): RedirectResponse
    {
        $gefunden = $request->user()->geraete()->findOrFail($geraet);
        $gefunden->delete();
        Protokoll::konto($request->user(), Bereich::Anmeldung, "{$request->user()->name} hat ein eigenes Gerät abgemeldet: {$gefunden->name}.");

        return back()->with('meldung', 'Das Gerät ist abgemeldet.');
    }

    public function andereAbmelden(Request $request): RedirectResponse
    {
        Geraete::andereAbmelden($request->user());
        Protokoll::konto($request->user(), Bereich::Anmeldung, "{$request->user()->name} hat alle anderen eigenen Geräte abgemeldet.");

        return back()->with('meldung', 'Alle anderen Geräte sind abgemeldet.');
    }
}
