<?php

namespace App\Http\Controllers;

use App\Enums\Bereich;
use App\Enums\Rolle;
use App\Models\Einladung;
use App\Models\Mandant;
use App\Models\Mitgliedschaft;
use App\Notifications\EinladungGesendet;
use App\Support\Mailversand;
use App\Support\Protokoll;
use App\Support\Satz;
use App\Support\Sprache;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Personen und Einladungen. Alle Zugriffe laufen über den eigenen Mandanten, fremde IDs ergeben 404. */
class PersonenController extends Controller
{
    public function zeigen(Mitgliedschaft $ich): Response
    {
        $mandant = $ich->mandant;

        return Inertia::render('Einstellungen/Haushalt', [
            'personen' => $mandant->mitgliedschaften()->with('user')->get()
                ->sortBy(fn ($m) => Str::lower($m->user->name))->values()
                ->map(fn ($m) => [
                    'id' => $m->id, 'name' => $m->user->name, 'rolle' => $m->rolle->value, 'ich' => $m->id === $ich->id,
                    'email' => $m->user->email,
                ]),
            'einladungen' => $mandant->einladungen()->orderBy('email')->get()
                ->map(fn ($e) => [
                    'id' => $e->id, 'email' => $e->email, 'rolle' => $e->rolle->value,
                    'gueltigBis' => $e->gueltig_bis->timezone(config('app.anzeige_zeitzone'))->format(Sprache::angabe('datum')),
                    'abgelaufen' => $e->gueltig_bis->isPast(),
                ]),
            // Nur direkt nach dem Einladen, danach ist der Link nirgends mehr abrufbar
            'einladungslink' => fn () => session('einladungslink'),
            'mailAktiv' => Mailversand::aktiv(),
        ]);
    }

    public function umbenennen(Request $request, Mitgliedschaft $ich): RedirectResponse
    {
        $ich->mandant->update($request->validate(['name' => 'required|string|max:100']));
        Protokoll::schreiben(Bereich::Einstellungen, ':name hat den Haushalt in „:haushalt“ umbenannt.', $ich->mandant_id, werte: ['name' => $request->user()->name, 'haushalt' => $ich->mandant->name]);

        return back()->with('meldung', __('Der Name des Haushalts ist gespeichert.'));
    }

    public function einladen(Request $request, Mitgliedschaft $ich): RedirectResponse
    {
        $daten = $request->validate(['email' => 'required|email|max:255', 'rolle' => ['required', Rule::enum(Rolle::class)]]);
        $email = Str::lower(trim($daten['email']));

        if ($ich->mandant->mitgliedschaften()->whereRelation('user', 'email', $email)->exists()) {
            throw ValidationException::withMessages(['email' => __('Diese Person gehört schon zum Haushalt.')]);
        }

        [$einladung, $link] = Einladung::ausstellen($ich->mandant, $email, Rolle::from($daten['rolle']));
        Notification::route('mail', $email)->notify((new EinladungGesendet($ich->mandant->name, $request->user()->name, $link))->locale(app()->getLocale()));
        Protokoll::schreiben(Bereich::Personen, ':name hat :email eingeladen.', $ich->mandant_id, werte: ['name' => $request->user()->name, 'email' => $email]);

        return back()->with('meldung', __('Einladung für :email erstellt.', ['email' => $einladung->email]))->with('einladungslink', $link);
    }

    public function zurueckziehen(Request $request, Mitgliedschaft $ich, int $einladung): RedirectResponse
    {
        $gefunden = $ich->mandant->einladungen()->findOrFail($einladung);
        $gefunden->delete();
        Protokoll::schreiben(Bereich::Personen, ':name hat die Einladung für :email zurückgezogen.', $ich->mandant_id, werte: ['name' => $request->user()->name, 'email' => $gefunden->email]);

        return back()->with('meldung', __('Die Einladung ist zurückgezogen, der Link gilt nicht mehr.'));
    }

    public function rolle(Request $request, Mitgliedschaft $ich, int $mitgliedschaft): RedirectResponse
    {
        $rolle = Rolle::from($request->validate(['rolle' => ['required', Rule::enum(Rolle::class)]])['rolle']);

        $ziel = $this->mitVerwalterschutz($ich->mandant, $mitgliedschaft, $rolle, fn (Mitgliedschaft $m) => $m->update(['rolle' => $rolle]));
        Protokoll::schreiben(Bereich::Personen, ':name hat die Rolle von :wem geändert: :rolle.', $ich->mandant_id,
            werte: ['name' => $request->user()->name, 'wem' => $ziel->user->name, 'rolle' => $rolle === Rolle::Verwalter ? Satz::satz('Verwalter') : Satz::satz('Mitglied')]);

        // Wer sich selbst herabstuft, darf die Verwaltung nicht mehr sehen
        $seite = $ziel->id === $ich->id && $rolle !== Rolle::Verwalter ? redirect()->route('einstellungen') : back();

        return $seite->with('meldung', __('Die Rolle ist geändert.'));
    }

    public function entfernen(Request $request, Mitgliedschaft $ich, int $mitgliedschaft): RedirectResponse
    {
        $ziel = $this->mitVerwalterschutz($ich->mandant, $mitgliedschaft, null, fn (Mitgliedschaft $m) => $m->delete());
        Protokoll::schreiben(Bereich::Personen, ':name hat den Zugang von :wem entfernt.', $ich->mandant_id, werte: ['name' => $request->user()->name, 'wem' => $ziel->user->name]);

        return back()->with('meldung', __('Der Zugang ist entfernt.'));
    }

    /** Änderung ausführen, aber nie den letzten Verwalter verlieren – auch nicht bei gleichzeitigen Anfragen */
    private function mitVerwalterschutz(Mandant $mandant, int $id, ?Rolle $neu, callable $aendern): Mitgliedschaft
    {
        return DB::transaction(function () use ($mandant, $id, $neu, $aendern) {
            Mandant::whereKey($mandant->id)->lockForUpdate()->first();
            $ziel = $mandant->mitgliedschaften()->with('user')->findOrFail($id);

            if ($ziel->istVerwalter() && $neu !== Rolle::Verwalter
                && $mandant->mitgliedschaften()->where('rolle', Rolle::Verwalter)->count() === 1) {
                throw ValidationException::withMessages(['personen' => __('Mindestens ein Verwalter muss bleiben.')]);
            }
            $aendern($ziel);

            return $ziel;
        });
    }
}
