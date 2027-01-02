<?php

namespace App\Http\Controllers;

use App\Enums\Bereich;
use App\Models\User;
use App\Support\Geraete;
use App\Support\Protokoll;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as Passwortregel;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class PasswortController extends Controller
{
    public function vergessen(): Response
    {
        return Inertia::render('Zugang/PasswortVergessen');
    }

    public function linkSenden(Request $request): RedirectResponse
    {
        $daten = $request->validate(['email' => 'required|email|max:255']);
        Password::sendResetLink(['email' => Str::lower(trim($daten['email']))]);

        // Immer dieselbe Antwort, damit niemand Konten ausprobieren kann
        return back()->with('meldung', __('Wenn es ein Konto mit dieser Adresse gibt, ist eine E-Mail mit einem Link unterwegs.'));
    }

    public function neu(Request $request, string $token): Response
    {
        return Inertia::render('Zugang/PasswortNeu', ['token' => $token, 'email' => $request->string('email')]);
    }

    public function speichern(Request $request): RedirectResponse
    {
        $daten = $request->validate([
            'token' => 'required|string',
            'email' => 'required|email|max:255',
            'password' => ['required', 'confirmed', 'max:1000', Passwortregel::defaults()],
        ]);
        $daten['email'] = Str::lower(trim($daten['email']));

        $status = Password::reset($daten, function (User $user, string $passwort) {
            $user->emailWechselVerwerfen()->forceFill(['password' => $passwort])->save();
            Geraete::andereAbmelden($user);
            Protokoll::konto($user, Bereich::Anmeldung, ':name hat über einen Link ein neues Passwort gesetzt.', werte: ['name' => $user->name]);
        });

        if ($status !== Password::PasswordReset) {
            throw ValidationException::withMessages(['email' => __('Der Link ist ungültig oder abgelaufen. Bitte einen neuen anfordern.')]);
        }

        return redirect()->route('login')->with('meldung', __('Dein neues Passwort ist gespeichert. Du kannst dich jetzt anmelden.'));
    }
}
