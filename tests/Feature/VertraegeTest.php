<?php

namespace Tests\Feature;

use App\Enums\Rolle;
use App\Models\Mandant;
use App\Models\User;
use App\Models\Vertrag;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

/** Läuft wie im Betrieb mit der eingeschränkten Datenbankrolle, damit die Zeilenregeln mit geprüft werden */
class VertraegeTest extends TestCase
{
    private Mandant $haushalt;

    private User $kim;

    private User $noa;

    private User $fremd;

    private const ANGABEN = [
        'name' => 'Haftpflicht', 'art' => 'versicherung', 'privat' => false, 'beginn' => '2019-04-01', 'laufzeit_monate' => 12,
        'danach' => 'verlaengert', 'verlaengerung_monate' => 12, 'frist_wert' => 3, 'frist_einheit' => 'monate', 'stichtag' => 'tag', 'betrag' => '68,50', 'zahlung_monate' => 12,
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-01 12:00');
        $this->haushalt = Mandant::create(['name' => 'Muster']);
        $this->kim = $this->person($this->haushalt, Rolle::Verwalter, ['name' => 'Kim']);
        $this->noa = $this->person($this->haushalt, Rolle::Mitglied, ['name' => 'Noa']);
        $this->fremd = $this->person(Mandant::create(['name' => 'Anderer']), Rolle::Verwalter);

        config(['database.anwendung' => ['rolle' => 'vv_test_app', 'passwort' => 'x']]);
        $this->artisan('app:datenbankrolle')->assertSuccessful();
        // Gilt bis zum Zurückrollen am Ende des Tests
        DB::statement('SET ROLE vv_test_app');
    }

    private function anlegen(User $wer, array $angaben = []): int
    {
        $ort = $this->actingAs($wer)->post('/vertraege', $angaben + self::ANGABEN)->assertSessionHasNoErrors()->headers->get('Location');

        return (int) basename($ort);
    }

    public function test_anlegen_und_ansehen(): void
    {
        $id = $this->anlegen($this->kim);
        $this->get("/vertraege/{$id}")->assertInertia(fn (AssertableInertia $s) => $s->component('Vertraege/Zeigen')
            ->where('vertrag.titel', 'Kündigen bis 31.12.2026')->where('vertrag.tage', 30)->where('vertrag.pruefen', true)
            ->where('vertrag.folge', "Ohne Kündigung verlängert sich der Vertrag am 01.04.2027 um 12 Monate. Das kostet 68,50\u{a0}€."));
        $this->get('/')->assertInertia(fn (AssertableInertia $s) => $s->where('anzahl', 1)->where('kostenJahr', "68,50\u{a0}€")->has('entscheiden', 1)->has('pruefen', 0));
        $this->actingAs($this->noa)->get('/vertraege')->assertInertia(fn (AssertableInertia $s) => $s->has('vertraege', 1));
    }

    public function test_nur_name_und_art_sind_pflicht(): void
    {
        $this->actingAs($this->kim)->post('/vertraege', [])->assertSessionHasErrors(['name', 'art']);
        $id = $this->anlegen($this->kim, ['beginn' => '', 'laufzeit_monate' => '', 'danach' => '', 'verlaengerung_monate' => '', 'frist_wert' => '', 'betrag' => '']);
        $this->get("/vertraege/{$id}")->assertInertia(fn (AssertableInertia $s) => $s->where('vertrag.unvollstaendig', true)->where('vertrag.preis', null));
        $this->put("/vertraege/{$id}/geprueft")->assertSessionHasErrors('allgemein');
    }

    public function test_objekt(): void
    {
        $id = $this->anlegen($this->kim, ['objekt' => '  auto  ']);
        $this->anlegen($this->noa, ['objekt' => 'Geschenk für Kim', 'privat' => true]);
        $this->anlegen($this->fremd, ['objekt' => 'AUTO']);
        $this->assertSame('auto', $this->sehen($this->kim, $id)['objekt']);

        // Andere Schreibweise ist dasselbe Objekt, die neueste gilt. Der fremde Haushalt bleibt unberührt.
        $this->anlegen($this->noa, ['objekt' => 'Auto']);
        $this->assertSame('Auto', $this->sehen($this->kim, $id)['objekt']);
        $this->actingAs($this->kim)->get('/vertraege/neu')->assertInertia(fn (AssertableInertia $s) => $s->where('objekte', ['Auto']));
        $this->actingAs($this->noa)->get('/vertraege/neu')->assertInertia(fn (AssertableInertia $s) => $s->where('objekte', ['Auto', 'Geschenk für Kim']));
        $this->actingAs($this->fremd)->get('/vertraege/neu')->assertInertia(fn (AssertableInertia $s) => $s->where('objekte', ['AUTO']));
        $this->actingAs($this->kim)->get('/vertraege')->assertDontSee('Geschenk');

        $this->put("/vertraege/{$id}", ['objekt' => str_repeat('a', 61)] + self::ANGABEN)->assertSessionHasErrors('objekt');
        $this->put("/vertraege/{$id}", ['objekt' => ' '] + self::ANGABEN)->assertSessionHasNoErrors();
        $this->get("/vertraege/{$id}")->assertInertia(fn (AssertableInertia $s) => $s->where('vertrag.objekt', null)->where('vertrag.verlauf.0.text', 'Geändert: Objekt'));
    }

    private function sehen(User $wer, int $id): array
    {
        return $this->actingAs($wer)->get("/vertraege/{$id}")->assertOk()->inertiaProps('vertrag');
    }

    public function test_liste_kennzeichnet_fehlende_angaben_fuer_die_filter(): void
    {
        $id = $this->anlegen($this->kim);
        $this->get('/vertraege')->assertInertia(fn (AssertableInertia $s) => $s->where('vertraege.0.ohneDokument', true)->where('vertraege.0.ohneBetrag', false));
        Vertrag::find($id)->forceFill(['betrag_cent' => null])->save();
        Vertrag::find($id)->dokumente()->create(['paperless_id' => 7, 'titel' => 'Police', 'rolle' => 'vertrag', 'user_id' => $this->kim->id]);
        $this->get('/vertraege')->assertInertia(fn (AssertableInertia $s) => $s->where('vertraege.0.ohneDokument', false)->where('vertraege.0.ohneBetrag', true));
    }

    #[TestWith(['1.234,56', 123456])]
    #[TestWith(['1.234', 123400])]
    #[TestWith(['12.99', 1299])]
    #[TestWith(['8,1 €', 810])]
    #[TestWith(['-5', null])]
    #[TestWith(['abc', null])]
    #[TestWith(['99999999', null])]
    public function test_betrag(string $eingabe, ?int $cent): void
    {
        $antwort = $this->actingAs($this->kim)->post('/vertraege', ['betrag' => $eingabe] + self::ANGABEN);
        $cent === null ? $antwort->assertSessionHasErrors('betrag') : $this->assertSame($cent, Vertrag::sole()->betrag_cent);
    }

    public function test_ungueltige_angaben_ergeben_meldungen(): void
    {
        $fremdeMitgliedschaft = $this->fremd->mitgliedschaften()->sole()->id;
        $falsch = ['name' => str_repeat('x', 151), 'art' => 'x', 'beginn' => '2026-02-30', 'laufzeit_ende' => '9999-01-01', 'laufzeit_monate' => 99999999999, 'frist_wert' => -1,
            'verlaengerung_monate' => 0, 'danach' => ['x'], 'zahlung_monate' => 7, 'zustaendig_id' => $fremdeMitgliedschaft, 'betrag' => ['1'], 'notizen' => ['x']];
        $this->actingAs($this->kim)->post('/vertraege', $falsch + self::ANGABEN)->assertSessionHasErrors(array_keys($falsch));
    }

    public function test_sonderzeichen_werden_nur_als_text_behandelt(): void
    {
        $text = "'; DROP TABLE vertraege; -- <script>alert(1)</script>";
        $id = $this->anlegen($this->kim, ['name' => $text, 'notizen' => $text]);
        $this->assertSame($text, Vertrag::sole()->notizen);
        $this->get("/vertraege/{$id}")->assertOk()->assertDontSee('<script>alert', false);
        foreach (['name', 'notizen', 'kundennummer'] as $feld) {
            $this->assertLessThan(500, $this->post('/vertraege', [$feld => "a\0b\xff"] + self::ANGABEN)->status(), $feld);
        }
    }

    public function test_geaenderte_fristangaben_brauchen_neue_pruefung(): void
    {
        $id = $this->anlegen($this->kim);
        $this->put("/vertraege/{$id}/geprueft")->assertSessionHasNoErrors();
        $this->put("/vertraege/{$id}", ['name' => 'Neu'] + self::ANGABEN);
        $this->assertTrue(Vertrag::sole()->geprueft);
        $this->put("/vertraege/{$id}", ['frist_wert' => 1] + self::ANGABEN);
        $this->assertFalse(Vertrag::sole()->geprueft);
    }

    public function test_unpassende_angaben_rechnen_nicht_mit(): void
    {
        $this->anlegen($this->kim, ['danach' => 'endet']);
        $this->assertNull(Vertrag::sole()->frist_wert);
        $this->assertNull(Vertrag::sole()->verlaengerung_monate);
    }

    public function test_besitzer_und_mandant_lassen_sich_nicht_mitschicken(): void
    {
        $this->anlegen($this->kim, ['besitzer_id' => $this->noa->id, 'mandant_id' => 999, 'geprueft' => true, 'id' => 77]);
        $v = Vertrag::sole();
        $this->assertSame([$this->kim->id, $this->haushalt->id, false], [$v->besitzer_id, $v->mandant_id, $v->geprueft]);
    }

    /** @return list<array{string, string}> jede Route mit einer Vertragsnummer */
    private function routen(int $id): array
    {
        return [['get', "/vertraege/{$id}"], ['get', "/vertraege/{$id}/bearbeiten"], ['put', "/vertraege/{$id}"], ['put', "/vertraege/{$id}/geprueft"], ['put', "/vertraege/{$id}/entscheidung"],
            ['delete', "/vertraege/{$id}"], ['put', "/vertraege/{$id}/wiederherstellen"], ['delete', "/vertraege/{$id}/endgueltig"]];
    }

    public function test_fremder_haushalt_kommt_nicht_heran(): void
    {
        $offen = $this->anlegen($this->kim);
        $geloescht = $this->anlegen($this->kim);
        $this->delete("/vertraege/{$geloescht}");
        $this->actingAs($this->fremd);
        foreach ([...$this->routen($offen), ...$this->routen($geloescht)] as [$art, $pfad]) {
            $this->{$art}($pfad, $art === 'get' ? [] : self::ANGABEN + ['aktion' => 'kuendigen'])->assertNotFound();
        }
        $this->get('/vertraege')->assertInertia(fn (AssertableInertia $s) => $s->has('vertraege', 0)->where('papierkorb', 0));
    }

    public function test_private_vertraege_sieht_nur_die_eigene_person(): void
    {
        $offen = $this->anlegen($this->noa, ['privat' => true, 'name' => 'Geheim', 'zustaendig_id' => $this->haushalt->mitgliedschaften()->first()->id]);
        $geloescht = $this->anlegen($this->noa, ['privat' => true, 'name' => 'Geheim']);
        $this->assertNull(Vertrag::find($offen)->zustaendig_id);
        $this->delete("/vertraege/{$geloescht}");
        $this->get('/')->assertInertia(fn (AssertableInertia $s) => $s->where('anzahl', 1));

        $this->actingAs($this->kim);
        foreach ([...$this->routen($offen), ...$this->routen($geloescht)] as [$art, $pfad]) {
            $this->{$art}($pfad, $art === 'get' ? [] : self::ANGABEN + ['aktion' => 'kuendigen'])->assertNotFound();
        }
        foreach (['/', '/termine', '/vertraege', '/vertraege/papierkorb'] as $pfad) {
            $this->get($pfad)->assertOk()->assertDontSee('Geheim');
        }
        $this->get('/')->assertInertia(fn (AssertableInertia $s) => $s->where('anzahl', 0)->where('kostenMonat', "0,00\u{a0}€"));
    }

    public function test_nur_der_besitzer_macht_einen_vertrag_privat(): void
    {
        $id = $this->anlegen($this->kim);
        $this->actingAs($this->noa)->put("/vertraege/{$id}", ['privat' => true] + self::ANGABEN)->assertSessionHasErrors('privat');
        $this->put("/vertraege/{$id}", ['name' => 'Von Noa'] + self::ANGABEN)->assertSessionHasNoErrors();
        $this->actingAs($this->kim)->put("/vertraege/{$id}", ['privat' => true] + self::ANGABEN)->assertSessionHasNoErrors();
        $this->actingAs($this->noa)->get("/vertraege/{$id}")->assertNotFound();
    }

    public function test_papierkorb(): void
    {
        $id = $this->anlegen($this->kim);
        $this->delete("/vertraege/{$id}/endgueltig")->assertNotFound();
        $this->delete("/vertraege/{$id}")->assertRedirect('/vertraege');
        $this->get("/vertraege/{$id}")->assertNotFound();
        $this->get('/vertraege/papierkorb')->assertInertia(fn (AssertableInertia $s) => $s->has('vertraege', 1));
        $this->put("/vertraege/{$id}/wiederherstellen");
        $this->get("/vertraege/{$id}")->assertOk();
        $this->delete("/vertraege/{$id}");
        $this->delete("/vertraege/{$id}/endgueltig")->assertSessionHasNoErrors();
        $this->assertSame(0, Vertrag::withTrashed()->count());

        // Aus einer Liste gelöscht, bleibt man dort. Die Seite des Vertrags selbst gibt es nicht mehr.
        foreach (['/' => '/', '/vertraege/%d' => '/vertraege'] as $von => $nach) {
            $id = $this->anlegen($this->kim);
            $this->from(sprintf($von, $id))->delete("/vertraege/{$id}")->assertRedirect($nach);
        }
    }

    public function test_vertraege_bleiben_wenn_eine_person_geht(): void
    {
        $noa = $this->noa->mitgliedschaften()->sole();
        $gemeinsam = $this->anlegen($this->noa, ['zustaendig_id' => $noa->id]);
        $privat = $this->anlegen($this->noa, ['privat' => true]);
        $this->actingAs($this->kim)->delete("/personen/{$noa->id}")->assertSessionHasNoErrors();
        $this->get("/vertraege/{$gemeinsam}")->assertInertia(fn (AssertableInertia $s) => $s->where('vertrag.zustaendig', null));
        $this->get("/vertraege/{$privat}")->assertNotFound();
        DB::statement('RESET ROLE');
        $this->assertSame(2, Vertrag::count());
    }

    public function test_zeilenregeln_greifen_ohne_mithilfe_der_anwendung(): void
    {
        $this->anlegen($this->noa, ['privat' => true]);
        $this->anlegen($this->noa);
        $als = fn (?User $u) => DB::select("SELECT set_config('app.mandant', ?, false), set_config('app.person', ?, false)",
            $u ? [$u->mitgliedschaften()->sole()->mandant_id, $u->id] : ['', '']);

        foreach ([[$this->noa, 2], [$this->kim, 1], [$this->fremd, 0], [null, 0]] as [$wer, $anzahl]) {
            $als($wer);
            $this->assertSame($anzahl, DB::table('vertraege')->count());
            $this->assertSame($anzahl, DB::table('verlauf')->count());
            $this->assertSame($anzahl, DB::table('vertraege')->update(['name' => 'x']));
        }
        $als($this->fremd);
        $this->expectExceptionMessage('row-level security');
        DB::table('vertraege')->insert(['mandant_id' => $this->haushalt->id, 'besitzer_id' => $this->fremd->id, 'name' => 'x', 'art' => 'abo']);
    }
}
