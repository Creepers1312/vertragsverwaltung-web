<?php

namespace App\Console\Commands;

use App\Models\Mitgliedschaft;
use App\Models\Vertrag;
use App\Notifications\Vertragserinnerung;
use App\Support\Anzeige;
use App\Support\Erinnerung;
use App\Support\Mailversand;
use App\Support\Sprache;
use App\Support\Zugriff;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Läuft tagsüber stündlich, arbeitet aber für jede Person nur einmal am Tag, ab der von ihr gewählten Uhrzeit. So wird ein verpasster Lauf nachgeholt,
 * ohne dass gerade erfasste Verträge sofort eine E-Mail auslösen.
 */
class Erinnern extends Command
{
    protected $signature = 'app:erinnern {--jetzt : Auch wenn heute schon geprüft wurde}';

    protected $description = 'Anstehende Kündigungstage per E-Mail melden';

    public function handle(): int
    {
        $heute = Anzeige::heute()->toDateString();
        $stunde = now(config('app.anzeige_zeitzone'))->hour;
        if (! Mailversand::aktiv()) {
            $this->warn('Es ist kein Mailserver eingestellt, Erinnerungen entfallen.');

            return self::SUCCESS;
        }

        $fehler = false;
        $verschickt = 0;
        foreach (Mitgliedschaft::with(['user', 'mandant'])->get()->groupBy('mandant_id') as $mitglieder) {
            foreach ($mitglieder as $m) {
                if (! $this->option('jetzt') && ($m->erinnerung_geprueft === $heute || $stunde < $m->user->erinnerung_stunde)) {
                    continue;
                }
                try {
                    Zugriff::als($m);
                    // Merken und Einreihen gehören zusammen, sonst ginge eine Erinnerung verloren oder käme doppelt
                    $verschickt += DB::transaction(function () use ($m, $mitglieder, $heute) {
                        $m->forceFill(['erinnerung_geprueft' => $heute])->save();

                        return $this->erinnern($m, $mitglieder);
                    });
                } catch (Throwable $e) {
                    report($e);
                    $fehler = true;
                } finally {
                    Zugriff::niemand();
                }
            }
        }
        if ($fehler) {
            $this->error('Nicht alle Erinnerungen konnten erstellt werden, siehe Protokoll.');

            return self::FAILURE;
        }
        $this->info(Anzeige::anzahl($verschickt, 'E-Mail', 'E-Mails').' eingereiht.');

        return self::SUCCESS;
    }

    /** @param Collection<int, Mitgliedschaft> $mitglieder */
    private function erinnern(Mitgliedschaft $m, Collection $mitglieder): int
    {
        $faellig = [];
        foreach ($m->vertraege()->orderBy('name')->get() as $v) {
            if (! $this->betrifft($v, $m, $mitglieder)) {
                continue;
            }
            $neu = 0;
            foreach (Erinnerung::anlaesse($v, $m->user) as $anlass) {
                $neu += DB::table('erinnerungen')->insertOrIgnore(['vertrag_id' => $v->id, 'user_id' => $m->user_id, 'anlass' => $anlass, 'created_at' => now()]);
            }
            if ($neu) {
                $lage = Sprache::als($m->user->sprache, fn () => $v->lage());
                $faellig[] = ['id' => $v->id, 'name' => $v->name, 'titel' => $lage->titel, 'folge' => $lage->folge, 'tage' => $lage->tage ?? PHP_INT_MAX];
            }
        }
        if (! $faellig) {
            return 0;
        }
        usort($faellig, fn ($a, $b) => $a['tage'] <=> $b['tage']);
        $m->user->notify(new Vertragserinnerung($m->user->name, $faellig));

        return 1;
    }

    /** Gemeinsame Verträge gehen an die zuständige Person. Gibt es keine oder will sie dafür keine E-Mails, an alle. */
    private function betrifft(Vertrag $v, Mitgliedschaft $m, Collection $mitglieder): bool
    {
        if ($v->privat || $v->zustaendig_id === null || $v->zustaendig_id === $m->id) {
            return true;
        }

        $zustaendig = $mitglieder->firstWhere('id', $v->zustaendig_id)?->user;

        return ! $zustaendig || ! Erinnerung::gewuenscht($v, $zustaendig);
    }
}
