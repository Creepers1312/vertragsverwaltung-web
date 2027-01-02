<?php

namespace Tests\Feature;

use App\Models\Mandant;
use App\Models\User;
use App\Models\Vertrag;
use App\Notifications\Vertragserinnerung;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class ErinnerungTest extends TestCase
{
    private Mandant $haushalt;

    private User $kim;

    private User $noa;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        $this->travelTo('2026-10-01 08:00');
        $this->haushalt = Mandant::create(['name' => 'Muster']);
        $this->kim = $this->person($this->haushalt, angaben: ['name' => 'Kim']);
        $this->noa = $this->person($this->haushalt, angaben: ['name' => 'Noa']);
        config(['database.anwendung' => ['rolle' => 'vv_test_app', 'passwort' => 'x']]);
        $this->artisan('app:datenbankrolle')->assertSuccessful();
        DB::statement('SET ROLE vv_test_app');
    }

    /** Vertrag mit Kündigungstag 31.12.2026 */
    private function vertrag(User $wer, array $andere = []): string
    {
        return $this->actingAs($wer)->post('/vertraege', $andere + ['name' => 'Haftpflicht', 'art' => 'versicherung', 'privat' => false, 'beginn' => '2019-04-01',
            'laufzeit_monate' => 12, 'danach' => 'verlaengert', 'verlaengerung_monate' => 12, 'frist_wert' => 3, 'frist_einheit' => 'monate', 'stichtag' => 'tag',
            'zahlung_monate' => 12])->assertSessionHasNoErrors()->headers->get('Location');
    }

    private function entscheiden(string $ort, array $daten): void
    {
        $this->put("{$ort}/entscheidung", $daten)->assertSessionHasNoErrors();
    }

    /** Ein Tageslauf. Ergebnis: wie viele E-Mails Kim und Noa dabei bekommen */
    private function lauf(string $tag): array
    {
        $this->travelTo("{$tag} 08:00");
        Notification::fake();
        $this->artisan('app:erinnern')->assertSuccessful();

        return array_map(fn (User $u) => Notification::sent($u, Vertragserinnerung::class)->count(), [$this->kim, $this->noa]);
    }

    private function text(User $wer): string
    {
        $mail = Notification::sent($wer, Vertragserinnerung::class)->sole()->toMail($wer);

        return $mail->subject.' '.$mail->render();
    }

    public function test_jede_stufe_kommt_einmal(): void
    {
        $this->vertrag($this->kim);
        $ergebnis = [];
        for ($tag = now()->toImmutable(); $tag->toDateString() <= '2027-01-02'; $tag = $tag->addDay()) {
            if ($this->lauf($tag->toDateString()) === [1, 1]) {
                $ergebnis[] = $tag->toDateString();
            }
        }
        $this->assertSame(['2026-11-01', '2026-12-01', '2026-12-24', '2026-12-30'], $ergebnis);
    }

    public function test_verpasster_lauf_wird_einmal_nachgeholt(): void
    {
        $this->vertrag($this->kim);
        $this->assertSame([1, 1], $this->lauf('2026-12-10'));
        $this->assertStringContainsString('Haftpflicht: Kündigen bis 31.12.2026', $this->text($this->kim));
        $this->assertSame([0, 0], $this->lauf('2026-12-11'));
    }

    public function test_nur_ein_lauf_am_tag(): void
    {
        $this->assertSame([0, 0], $this->lauf('2026-12-10'));
        $this->vertrag($this->kim);
        $this->assertSame([0, 0], $this->lauf('2026-12-10'));
        $this->assertSame([1, 1], $this->lauf('2026-12-11'));
    }

    public function test_private_vertraege_gehen_nur_an_die_eigene_person(): void
    {
        $this->vertrag($this->noa, ['privat' => true, 'name' => 'Geheim']);
        $this->vertrag($this->noa, ['name' => 'Gemeinsam']);
        $this->assertSame([1, 1], $this->lauf('2026-12-10'));
        $this->assertStringNotContainsString('Geheim', $this->text($this->kim));
        $this->assertStringContainsString('Geheim', $this->text($this->noa));
        $this->assertStringContainsString('2 Verträge', $this->text($this->noa));
    }

    public function test_zustaendige_person_und_vertretung(): void
    {
        $this->vertrag($this->kim, ['zustaendig_id' => $this->noa->mitgliedschaften()->sole()->id]);
        $this->assertSame([0, 1], $this->lauf('2026-11-05'));
        $this->actingAs($this->noa)->put('/einstellungen/erinnerungen', ['tage' => []])->assertSessionHasNoErrors();
        $this->assertSame([1, 0], $this->lauf('2026-12-05'));
    }

    public function test_entschiedenes_erinnert_nicht_mehr(): void
    {
        $ort = $this->vertrag($this->kim);
        $this->travelTo('2026-11-05 12:00');
        $this->entscheiden($ort, ['aktion' => 'behalten', 'frist' => '2026-12-31']);
        $this->assertSame([0, 0], $this->lauf('2026-12-10'));
        $this->assertSame([1, 1], $this->lauf('2027-11-01'));
    }

    public function test_spaeter_meldet_sich_wieder(): void
    {
        $ort = $this->vertrag($this->kim);
        $this->lauf('2026-12-02');
        $this->entscheiden($ort, ['aktion' => 'spaeter', 'frist' => '2026-12-31']);
        $this->assertSame([0, 0], $this->lauf('2026-12-08'));
        $this->assertSame([1, 1], $this->lauf('2026-12-09'));
        $this->assertSame([0, 0], $this->lauf('2026-12-10'));
    }

    public function test_kuendigung_wird_begleitet(): void
    {
        $ort = $this->vertrag($this->kim);
        $this->lauf('2026-12-02');
        $this->entscheiden($ort, ['aktion' => 'kuendigen']);
        $this->assertSame([1, 1], $this->lauf('2026-12-03'));
        $this->assertStringContainsString('Kündigung verschicken', $this->text($this->kim));
        $this->assertSame([1, 1], $this->lauf('2027-01-01'));
        $this->assertStringContainsString('ist vorbei', $this->text($this->kim));

        $this->entscheiden($ort, ['aktion' => 'verschickt', 'verschickt_am' => '2026-12-30']);
        $this->assertSame([0, 0], $this->lauf('2027-01-12'));
        $this->assertSame([1, 1], $this->lauf('2027-01-13'));
        $this->assertSame([0, 0], $this->lauf('2027-01-14'));
        $this->entscheiden($ort, ['aktion' => 'bestaetigt', 'endet_am' => '2027-03-31']);
        $this->assertSame([0, 0], $this->lauf('2027-03-20'));
    }

    public function test_kuendigungen_lassen_sich_einzeln_ausschalten(): void
    {
        $ort = $this->vertrag($this->kim, ['zustaendig_id' => $this->noa->mitgliedschaften()->sole()->id]);
        $this->actingAs($this->noa)->put('/einstellungen/erinnerungen', ['kuendigung' => false])->assertSessionHasNoErrors();
        $this->assertSame([60, 30, 7, 1], $this->noa->refresh()->erinnerung_tage);
        $this->assertSame([0, 1], $this->lauf('2026-12-02'));
        $this->entscheiden($ort, ['aktion' => 'kuendigen']);
        $this->assertSame([0, 1], $this->lauf('2026-12-03'));
        // Ab hier will Noa nichts mehr wissen, also springt Kim ein
        $this->assertSame([1, 0], $this->lauf('2027-01-01'));
        $this->entscheiden($ort, ['aktion' => 'verschickt', 'verschickt_am' => '2026-12-30']);
        $this->assertSame([1, 0], $this->lauf('2027-01-13'));

        // Umgekehrt: nur Kündigungen, keine Fristen
        $this->put('/einstellungen/erinnerungen', ['tage' => [], 'kuendigung' => true])->assertSessionHasNoErrors();
        $this->assertSame([0, 1], $this->lauf('2027-01-27'));
    }

    public function test_jede_person_waehlt_ihre_uhrzeit(): void
    {
        $this->vertrag($this->kim);
        $this->actingAs($this->noa)->put('/einstellungen/erinnerungen', ['stunde' => 18])->assertSessionHasNoErrors();
        $this->put('/einstellungen/erinnerungen', ['stunde' => 3])->assertSessionHasErrors('stunde');
        $ergebnis = [];
        foreach (range(6, 21) as $stunde) {
            $this->travelTo(CarbonImmutable::parse("2026-12-10 {$stunde}:00", config('app.anzeige_zeitzone')));
            Notification::fake();
            $this->artisan('app:erinnern')->assertSuccessful();
            foreach ([$this->kim, $this->noa] as $wer) {
                if (Notification::sent($wer, Vertragserinnerung::class)->isNotEmpty()) {
                    $ergebnis[$wer->name][] = $stunde;
                }
            }
        }
        $this->assertSame(['Kim' => [7], 'Noa' => [18]], $ergebnis);
    }

    public function test_papierkorb_und_entzogener_zugang(): void
    {
        $this->delete($this->vertrag($this->kim));
        $this->vertrag($this->noa, ['privat' => true]);
        $this->noa->mitgliedschaften()->sole()->delete();
        $this->assertSame([0, 0], $this->lauf('2026-12-10'));
    }

    public function test_ohne_mailserver_geht_keine_erinnerung_verloren(): void
    {
        $this->vertrag($this->kim);
        config(['mail.default' => 'log']);
        $this->assertSame([0, 0], $this->lauf('2026-12-10'));
        config(['mail.default' => 'array']);
        $this->assertSame([1, 1], $this->lauf('2026-12-10'));
    }

    public function test_zugriff_endet_nach_dem_lauf(): void
    {
        $this->vertrag($this->kim);
        $this->lauf('2026-12-10');
        $this->assertSame(0, Vertrag::count());
        $this->assertSame(0, DB::table('erinnerungen')->count());
    }

    public function test_einstellung_und_schutz_der_email(): void
    {
        $this->actingAs($this->kim)->put('/einstellungen/erinnerungen', ['tage' => [5]])->assertSessionHasErrors('tage.0');
        $this->put('/einstellungen/erinnerungen', ['tage' => 'x'])->assertSessionHasErrors('tage');
        $this->put('/einstellungen/erinnerungen', ['tage' => ['7', '90']])->assertSessionHasNoErrors();
        $this->assertSame([90, 7], $this->kim->refresh()->erinnerung_tage);

        $this->vertrag($this->noa, ['name' => '[Klick](http://boese.test) ![](http://boese.test/x.png)']);
        $this->lauf('2026-12-28');
        $this->assertDoesNotMatchRegularExpression('/<[^>]*boese/', $this->text($this->kim));
    }
}
