<?php

namespace App\Http\Controllers;

use App\Enums\Rolle;
use App\Models\Einladung;
use App\Models\Mandant;
use App\Models\Mitgliedschaft;
use App\Notifications\EinladungGesendet;
use App\Support\Sicherung;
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
                    'email' => $ich->istVerwalter() ? $m->user->email : null,
                ]),
            'einladungen' => ! $ich->istVerwalter() ? [] : $mandant->einladungen()->orderBy('email')->get()
                ->map(fn ($e) => [
                    'id' => $e->id, 'email' => $e->email, 'rolle' => $e->rolle->value,
                    'gueltigBis' => $e->gueltig_bis->timezone(config('app.anzeige_zeitzone'))->format('d.m.Y'),
                    'abgelaufen' => $e->gueltig_bis->isPast(),
                ]),
            // Nur direkt nach dem Einladen, danach ist der Link nirgends mehr abrufbar
            'einladungslink' => fn () => session('einladungslink'),
            'sicherung' => $ich->istVerwalter() ? Sicherung::text() : null,
            'mailAktiv' => config('mail.default') !== 'log',
        ]);
    }

    public function umbenennen(Request $request, Mitgliedschaft $ich): RedirectResponse
    {
        $ich->mandant->update($request->validate(['name' => 'required|string|max:100']));

        return back()->with('meldung', 'Der Name des Haushalts ist gespeichert.');
    }

    public function einladen(Request $request, Mitgliedschaft $ich): RedirectResponse
    {
        $daten = $request->validate(['email' => 'required|email|max:255', 'rolle' => ['required', Rule::enum(Rolle::class)]]);
        $email = Str::lower(trim($daten['email']));

        if ($ich->mandant->mitgliedschaften()->whereRelation('user', 'email', $email)->exists()) {
            throw ValidationException::withMessages(['email' => 'Diese Person gehört schon zum Haushalt.']);
        }

        [$einladung, $link] = Einladung::ausstellen($ich->mandant, $email, Rolle::from($daten['rolle']));
        Notification::route('mail', $email)->notify(new EinladungGesendet($ich->mandant->name, $request->user()->name, $link));

        return back()->with('meldung', "Einladung für {$einladung->email} erstellt.")->with('einladungslink', $link);
    }

    public function zurueckziehen(Mitgliedschaft $ich, int $einladung): RedirectResponse
    {
        $ich->mandant->einladungen()->findOrFail($einladung)->delete();

        return back()->with('meldung', 'Die Einladung ist zurückgezogen, der Link gilt nicht mehr.');
    }

    public function rolle(Request $request, Mitgliedschaft $ich, int $mitgliedschaft): RedirectResponse
    {
        $rolle = Rolle::from($request->validate(['rolle' => ['required', Rule::enum(Rolle::class)]])['rolle']);

        $this->mitVerwalterschutz($ich->mandant, $mitgliedschaft, $rolle, fn (Mitgliedschaft $m) => $m->update(['rolle' => $rolle]));

        return back()->with('meldung', 'Die Rolle ist geändert.');
    }

    public function entfernen(Mitgliedschaft $ich, int $mitgliedschaft): RedirectResponse
    {
        $this->mitVerwalterschutz($ich->mandant, $mitgliedschaft, null, fn (Mitgliedschaft $m) => $m->delete());

        return back()->with('meldung', 'Der Zugang ist entfernt.');
    }

    /** Änderung ausführen, aber nie den letzten Verwalter verlieren – auch nicht bei gleichzeitigen Anfragen */
    private function mitVerwalterschutz(Mandant $mandant, int $id, ?Rolle $neu, callable $aendern): void
    {
        DB::transaction(function () use ($mandant, $id, $neu, $aendern) {
            Mandant::whereKey($mandant->id)->lockForUpdate()->first();
            $ziel = $mandant->mitgliedschaften()->findOrFail($id);

            if ($ziel->istVerwalter() && $neu !== Rolle::Verwalter
                && $mandant->mitgliedschaften()->where('rolle', Rolle::Verwalter)->count() === 1) {
                throw ValidationException::withMessages(['personen' => 'Mindestens ein Verwalter muss bleiben.']);
            }
            $aendern($ziel);
        });
    }
}
