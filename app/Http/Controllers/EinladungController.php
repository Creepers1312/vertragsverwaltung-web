<?php

namespace App\Http\Controllers;

use App\Enums\Bereich;
use App\Models\Einladung;
use App\Models\Mitgliedschaft;
use App\Models\User;
use App\Support\Anmeldung;
use App\Support\Protokoll;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class EinladungController extends Controller
{
    public function zeigen(string $token): Response
    {
        $einladung = Einladung::finden($token);

        return Inertia::render('Zugang/Einladung', $einladung ? [
            'token' => $token,
            'email' => $einladung->email,
            'haushaltName' => $einladung->mandant->name,
            'kontoVorhanden' => User::where('email', $einladung->email)->exists(),
        ] : ['token' => null]);
    }

    public function annehmen(Request $request, string $token): RedirectResponse
    {
        $user = DB::transaction(function () use ($request, $token) {
            // Zeile sperren: ein Link lässt sich nur einmal einlösen
            $einladung = Einladung::finden($token)?->newQuery()->where('token_hash', hash('sha256', $token))->lockForUpdate()->first();
            if (! $einladung) {
                throw ValidationException::withMessages(['password' => __('Die Einladung ist ungültig oder abgelaufen.')]);
            }

            $user = User::where('email', $einladung->email)->first();
            if ($user) {
                // Eine Einladung darf nie das Passwort eines vorhandenen Kontos ersetzen
                $request->validate(['password' => 'required|string|max:1000']);
                if (! Hash::check($request->string('password'), $user->password)) {
                    throw ValidationException::withMessages(['password' => __('Das Passwort stimmt nicht.')]);
                }
            } else {
                $daten = $request->validate([
                    'name' => 'required|string|max:100',
                    'password' => ['required', 'confirmed', 'max:1000', Password::defaults()],
                ]);
                $user = User::create([...$daten, 'email' => $einladung->email, 'sprache' => app()->getLocale()]);
            }

            Mitgliedschaft::firstOrCreate(
                ['mandant_id' => $einladung->mandant_id, 'user_id' => $user->id],
                ['rolle' => $einladung->rolle],
            );
            $einladung->delete();
            Protokoll::schreiben(Bereich::Personen, ':name ist dem Haushalt beigetreten.', $einladung->mandant_id, werte: ['name' => $user->name]);

            return $user;
        });

        $request->session()->forget('url.intended');

        return Anmeldung::nachPasswort($request, $user, meldung: __('Willkommen! Dein Zugang ist eingerichtet.'));
    }
}
