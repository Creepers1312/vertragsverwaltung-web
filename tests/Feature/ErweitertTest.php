<?php

namespace Tests\Feature;

use App\Enums\Bereich;
use App\Enums\Rolle;
use App\Jobs\DokumentAbholen;
use App\Models\Mandant;
use App\Models\User;
use App\Notifications\Vertragserinnerung;
use App\Support\Protokoll;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia;
use RuntimeException;
use Tests\TestCase;

class ErweitertTest extends TestCase
{
    private Mandant $haushalt;

    private User $kim;

    private User $noa;

    private User $fremd;

    protected function setUp(): void
    {
        parent::setUp();
        $this->haushalt = Mandant::create(['name' => 'Muster']);
        $this->kim = $this->person($this->haushalt, Rolle::Verwalter, ['name' => 'Kim']);
        $this->noa = $this->person($this->haushalt, Rolle::Mitglied, ['name' => 'Noa']);
        $this->fremd = $this->person(Mandant::create(['name' => 'Andere']), Rolle::Verwalter, ['name' => 'Alex']);
        // Wie im Betrieb: die Anwendung darf Dateiliste und erledigte Aufträge nicht selbst ändern
        config(['database.anwendung' => ['rolle' => 'vv_test_app', 'passwort' => 'x']]);
        $this->artisan('app:datenbankrolle')->assertSuccessful();
        DB::statement('SET ROLE vv_test_app');
    }

    /** Was im Betrieb docker/sichern.sh mit dem Eigentümer-Zugang schreibt */
    private function alsDienst(callable $schreiben): void
    {
        DB::statement('RESET ROLE');
        $schreiben();
        DB::statement('SET ROLE vv_test_app');
    }

    private function dateien(string ...$namen): void
    {
        foreach ($namen as $name) {
            $this->alsDienst(fn () => DB::table('sicherungsdateien')->insert(['datei' => "vv_{$name}.sql.gz", 'groesse' => 1_250_000]));
        }
    }

    /** @return list<string> */
    private function texte(User $wer, string $abfrage = ''): array
    {
        return array_column($this->actingAs($wer)->get('/einstellungen/erweitert'.$abfrage)->assertOk()->inertiaProps('protokoll.eintraege'), 'text');
    }

    public function test_nur_der_verwalter_des_ersten_haushalts_verwaltet_sicherungen(): void
    {
        $this->dateien('2027-01-01_030000_taeglich', '2027-01-02_030000_taeglich');
        $loeschen = ['datei' => 'vv_2027-01-01_030000_taeglich.sql.gz', 'aktuell' => 'password'];

        $this->actingAs($this->noa)->get('/einstellungen/erweitert')->assertForbidden();
        $this->actingAs($this->fremd)->get('/einstellungen/erweitert')->assertInertia(fn (AssertableInertia $s) => $s->where('sicherung', null));
        foreach ([$this->noa, $this->fremd] as $wer) {
            $this->actingAs($wer)->post('/einstellungen/sicherungen')->assertForbidden();
            $this->delete('/einstellungen/sicherungen', $loeschen)->assertForbidden();
            $this->put('/einstellungen/sicherungen/aufbewahrung', ['tage' => 7, 'aktuell' => 'password'])->assertForbidden();
        }
        $this->assertDatabaseEmpty('sicherungsauftraege');
        $this->assertDatabaseEmpty('sicherungseinstellungen');
    }

    public function test_sicherungen_auflisten_und_beauftragen(): void
    {
        $this->dateien('2027-01-01_030000_taeglich', '2027-01-03_101500_vor-Update', '2027-01-02_120000_vor-Umzug');
        $this->actingAs($this->kim)->get('/einstellungen/erweitert')->assertInertia(fn (AssertableInertia $s) => $s
            ->where('sicherung.dateien.0', ['datei' => 'vv_2027-01-03_101500_vor-Update.sql.gz', 'zeit' => '03.01.2027, 10:15 Uhr', 'anlass' => 'Vor einem Update', 'groesse' => "1,3\u{a0}MB", 'neueste' => true])
            ->where('sicherung.dateien.1.anlass', 'Von Hand: vor-Umzug')
            ->where('sicherung.dateien.2.anlass', 'Täglich')
            ->where('sicherung.zuletzt', 'Noch keine'));

        $this->post('/einstellungen/sicherungen')->assertSessionHasNoErrors();
        $this->post('/einstellungen/sicherungen')->assertSessionHasNoErrors();
        $this->assertSame('sichern', DB::table('sicherungsauftraege')->sole()->art);
        $auftraege = fn () => $this->get('/einstellungen/erweitert')->inertiaProps('sicherung.auftraege');
        $this->assertSame(['sichert' => true, 'loescht' => [], 'langsam' => false, 'fehler' => null], $auftraege());
        $this->travel(3)->minutes();
        $this->assertTrue($auftraege()['langsam']);
        $this->alsDienst(fn () => DB::table('sicherungsauftraege')->update(['erledigt_am' => now(), 'fehler' => 'Ging nicht.']));
        $this->assertSame(['sichert' => false, 'loescht' => [], 'langsam' => false, 'fehler' => 'Ging nicht.'], $auftraege());
    }

    public function test_loeschen_verlangt_passwort_und_schont_die_neueste(): void
    {
        $this->dateien('2027-01-01_030000_taeglich', '2027-01-02_030000_taeglich');
        $loeschen = fn (string $datei, string $passwort = 'password') => $this->actingAs($this->kim)->delete('/einstellungen/sicherungen', ['datei' => $datei, 'aktuell' => $passwort]);

        $loeschen('vv_2027-01-01_030000_taeglich.sql.gz', 'falsch')->assertSessionHasErrors('aktuell');
        $loeschen('vv_2027-01-02_030000_taeglich.sql.gz')->assertSessionHasErrors('aktuell');
        $loeschen('../../etc/passwd')->assertNotFound();
        $this->assertDatabaseEmpty('sicherungsauftraege');
        $loeschen('vv_2027-01-01_030000_taeglich.sql.gz')->assertSessionHasNoErrors();
        $this->assertSame('vv_2027-01-01_030000_taeglich.sql.gz', DB::table('sicherungsauftraege')->sole()->datei);
    }

    public function test_aufbewahrung_gilt_vor_der_env(): void
    {
        config(['app.sicherung_tage' => 21]);
        $tage = fn () => $this->actingAs($this->kim)->get('/einstellungen/erweitert')->inertiaProps('sicherung');
        $this->assertSame(21, $tage()['tage']);
        $this->assertContains(21, $tage()['stufen']);

        $speichern = fn (int $n, string $passwort = 'password') => $this->put('/einstellungen/sicherungen/aufbewahrung', ['tage' => $n, 'aktuell' => $passwort]);
        $speichern(7, 'falsch')->assertSessionHasErrors('aktuell');
        $speichern(8)->assertSessionHasErrors('tage');
        $speichern(0)->assertSessionHasNoErrors();
        $this->travel(5)->days();
        $this->assertFalse($tage()['fehlt']);
        // Nach dem Einschalten bleibt Zeit bis zur ersten Sicherung
        $speichern(90)->assertSessionHasNoErrors();
        $this->assertSame([90, false], [$tage()['tage'], $tage()['fehlt']]);
        $this->travel(3)->days();
        $this->assertTrue($tage()['fehlt']);
    }

    public function test_protokoll_trennt_haushalte(): void
    {
        Protokoll::schreiben(Bereich::EMail, 'Installation');
        $this->post('/anmelden', ['email' => $this->noa->email, 'password' => 'falsch']);
        $this->post('/anmelden', ['email' => 'Geheim-als-Adresse', 'password' => 'falsch']);
        $this->post('/anmelden', ['email' => $this->fremd->email, 'password' => 'password']);

        $this->assertSame(['Alex hat sich angemeldet.'], $this->texte($this->fremd));
        $this->assertSame(['Anmeldung mit unbekannter E-Mail-Adresse.', 'Anmeldung mit falschem Passwort bei Noa.', 'Installation'], $this->texte($this->kim));
        $this->assertSame(['Anmeldung mit unbekannter E-Mail-Adresse.', 'Anmeldung mit falschem Passwort bei Noa.'], $this->texte($this->kim, '?bereich=probleme'));
        $this->assertSame(['Installation'], $this->texte($this->kim, '?bereich=email'));
        $this->assertCount(3, $this->texte($this->kim, '?bereich=gibtesnicht'));
        $this->assertStringNotContainsStringIgnoringCase('Geheim-als-Adresse', DB::table('protokoll')->get()->toJson());
    }

    public function test_aenderungen_an_personen_stehen_im_protokoll(): void
    {
        $noa = $this->noa->mitgliedschaften()->sole()->id;
        $this->actingAs($this->kim)->post('/personen/einladungen', ['email' => 'neu@example.test', 'rolle' => 'mitglied']);
        $this->put("/personen/{$noa}", ['rolle' => 'verwalter']);
        $this->delete("/personen/{$noa}");
        $this->assertSame(['Kim hat den Zugang von Noa entfernt.', 'Kim hat die Rolle von Noa geändert: Verwalter.', 'Kim hat neu@example.test eingeladen.'], $this->texte($this->kim, '?bereich=personen'));
        $this->assertSame(['E-Mail verschickt: Einladung.'], $this->texte($this->kim, '?bereich=email'));
        $this->assertSame([], $this->texte($this->fremd));
    }

    public function test_fehler_ohne_angaben_aus_vertraegen(): void
    {
        Route::middleware('web')->get('/kaputt/{vertrag}', fn () => throw new RuntimeException('Geschenk für Noa'));
        $this->get('/kaputt/4711')->assertServerError();
        $this->get('/kaputt/4711')->assertServerError();
        $eintrag = DB::table('protokoll')->sole();
        $this->assertSame([null, 'fehler', 'fehler'], [$eintrag->mandant_id, $eintrag->bereich, $eintrag->stufe]);
        $this->assertStringContainsString('RuntimeException in ', $eintrag->details);
        $this->assertStringContainsString('GET /kaputt/{vertrag}', $eintrag->details);
        $this->assertStringNotContainsString('Geschenk', json_encode($eintrag));
        $this->assertStringNotContainsString('4711', json_encode($eintrag));
        $this->get('/gibt-es-nicht')->assertNotFound();
        $this->assertDatabaseCount('protokoll', 1);
    }

    public function test_gescheiterte_aufgaben_und_aufraeumen(): void
    {
        Protokoll::aufgabeGescheitert(Vertragserinnerung::class);
        $this->travel(Protokoll::TAGE - 1)->days();
        Protokoll::aufgabeGescheitert(DokumentAbholen::class);
        $this->travel(2)->days();
        Protokoll::aufraeumen();
        $this->assertSame(['Ein hochgeladenes Dokument ließ sich nicht aus Paperless abholen.'], DB::table('protokoll')->pluck('text')->all());
    }

    public function test_protokoll_blaettert(): void
    {
        foreach (range(1, 30) as $n) {
            Protokoll::schreiben(Bereich::Personen, "Eintrag {$n}", $this->haushalt->id);
        }
        $this->assertSame('Eintrag 30', $this->texte($this->kim)[0]);
        $this->assertSame(['Eintrag 5', 'Eintrag 4', 'Eintrag 3', 'Eintrag 2', 'Eintrag 1'], $this->texte($this->kim, '?seite=2'));
    }
}
