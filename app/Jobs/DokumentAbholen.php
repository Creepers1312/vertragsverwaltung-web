<?php

namespace App\Jobs;

use App\Exceptions\PaperlessFehler;
use App\Models\Dokument;
use App\Models\Mitgliedschaft;
use App\Support\Paperless;
use App\Support\Satz;
use App\Support\Zugriff;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;

/** Fragt nach dem Hochladen so lange nach, bis Paperless-ngx das Dokument verarbeitet und eine Nummer vergeben hat */
class DokumentAbholen implements ShouldQueue
{
    use Queueable;

    public int $tries = 0;

    public int $timeout = 60;

    public function __construct(private int $dokument, private int $mitgliedschaft, private string $aufgabe) {}

    public function retryUntil(): \DateTimeInterface
    {
        return now()->addDay();
    }

    public function handle(): void
    {
        $ich = Mitgliedschaft::with('mandant')->find($this->mitgliedschaft);
        if (! $ich) {
            return;
        }
        try {
            Zugriff::als($ich);
            // Gelöst, gelöscht oder nicht mehr sichtbar: nichts mehr zu tun
            $dokument = Dokument::whereIn('vertrag_id', $ich->vertraege()->withTrashed()->select('id'))->whereNull('paperless_id')->find($this->dokument);
            if ($dokument) {
                $this->abholen($dokument, $ich);
            }
        } finally {
            Zugriff::niemand();
        }
    }

    private function abholen(Dokument $dokument, Mitgliedschaft $ich): void
    {
        $zugang = Paperless::fuer($ich);
        if (! $zugang) {
            $dokument->update(['fehler' => Satz::text('Dein Paperless-Zugang wurde getrennt. Verknüpfe das Dokument von Hand.')]);

            return;
        }
        try {
            $ergebnis = $zugang->aufgabe($this->aufgabe);
            if ($ergebnis === null) {
                $this->spaeter();

                return;
            }
            if ($ergebnis === 0) {
                $dokument->update(['fehler' => Satz::text('Paperless konnte die Datei nicht verarbeiten. Den Grund findest du dort unter „Dateiaufgaben“.')]);

                return;
            }
            $d = $zugang->dokument($ergebnis);
            $rolle = $zugang->rolle($d);
        } catch (PaperlessFehler $e) {
            if ($e->gibtEsNicht) {
                $dokument->update(['fehler' => Satz::text('Das Dokument liegt in Paperless, aber du darfst es dort nicht sehen.')]);
            } else {
                $this->spaeter();
            }

            return;
        }

        DB::transaction(function () use ($dokument, $d, $rolle) {
            // Dieselbe Datei kann schon am Vertrag hängen
            if (Dokument::where('vertrag_id', $dokument->vertrag_id)->where('paperless_id', $d['id'])->exists()) {
                $dokument->delete();
            } else {
                $dokument->update(['paperless_id' => $d['id'], 'titel' => $d['titel'], 'datum' => $d['datum'], 'rolle' => $rolle, 'fehler' => null]);
            }
        });
    }

    /** Erst schnell, dann immer seltener */
    private function spaeter(): void
    {
        $this->release(match (true) {
            $this->attempts() < 15 => 3,
            $this->attempts() < 40 => 30,
            default => 600,
        });
    }
}
