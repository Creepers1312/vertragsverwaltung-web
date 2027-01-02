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
        Protokoll::konto($request->user(), Bereich::Anmeldung, ':name hat ein eigenes Gerät abgemeldet: :geraet.', werte: ['name' => $request->user()->name, 'geraet' => Geraete::satz($gefunden->name)]);

        return back()->with('meldung', __('Das Gerät ist abgemeldet.'));
    }

    public function andereAbmelden(Request $request): RedirectResponse
    {
        Geraete::andereAbmelden($request->user());
        Protokoll::konto($request->user(), Bereich::Anmeldung, ':name hat alle anderen eigenen Geräte abgemeldet.', werte: ['name' => $request->user()->name]);

        return back()->with('meldung', __('Alle anderen Geräte sind abgemeldet.'));
    }
}
