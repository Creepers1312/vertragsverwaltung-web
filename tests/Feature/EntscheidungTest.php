<?php

namespace Tests\Feature;

use App\Enums\Stand;
use App\Models\Mandant;
use App\Models\User;
use App\Models\Vertrag;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class EntscheidungTest extends TestCase
{
    private User $kim;

    private string $pfad;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-01 12:00');
        $this->kim = $this->person(Mandant::create(['name' => 'Muster']), angaben: ['name' => 'Kim']);
        config(['database.anwendung' => ['rolle' => 'vv_test_app', 'passwort' => 'x']]);
        $this->artisan('app:datenbankrolle')->assertSuccessful();
        DB::statement('SET ROLE vv_test_app');

        // Kündigungstag 31.12.2026, danach 31.12.2027
        $this->pfad = parse_url($this->actingAs($this->kim)->post('/vertraege', $this->angaben())->headers->get('Location'), PHP_URL_PATH);
    }

    private function angaben(array $andere = []): array
    {
        return $andere + ['name' => 'Haftpflicht', 'art' => 'versicherung', 'privat' => false, 'beginn' => '2019-04-01', 'laufzeit_monate' => 12, 'danach' => 'verlaengert',
            'verlaengerung_monate' => 12, 'frist_wert' => 3, 'frist_einheit' => 'monate', 'stichtag' => 'tag', 'betrag' => '61', 'zahlung_monate' => 12];
    }

    private function entscheiden(string $aktion, array $daten = [])
    {
        return $this->put("{$this->pfad}/entscheidung", ['aktion' => $aktion] + $daten);
    }

    private function zuEntscheiden(int $anzahl): void
    {
        $this->get('/')->assertInertia(fn (AssertableInertia $s) => $s->has('entscheiden', $anzahl));
    }

    public function test_behalten_gilt_bis_zum_naechsten_kuendigungstag(): void
    {
        $this->zuEntscheiden(1);
        $this->entscheiden('behalten', ['frist' => '2026-12-31'])->assertSessionHasNoErrors();
        $this->zuEntscheiden(0);
        $this->travelTo('2027-09-01');
        $this->zuEntscheiden(0);
        $this->travelTo('2027-10-15');
        $this->zuEntscheiden(1);
    }

    public function test_entscheidung_nur_fuer_die_angezeigte_frist(): void
    {
        $this->entscheiden('behalten')->assertSessionHasErrors('allgemein');
        $this->travelTo('2027-10-15');
        $this->entscheiden('behalten', ['frist' => '2026-12-31'])->assertSessionHasErrors('allgemein');
        $this->assertNull(Vertrag::sole()->behalten_frist);
    }

    public function test_spaeter_fragt_rechtzeitig_wieder(): void
    {
        $this->entscheiden('spaeter', ['frist' => '2026-12-31'])->assertSessionHasNoErrors();
        $this->zuEntscheiden(0);
        $this->travelTo('2026-12-08 12:00');
        $this->zuEntscheiden(1);

        $this->travelTo('2026-12-28 12:00');
        $this->entscheiden('spaeter', ['frist' => '2026-12-31']);
        $this->assertSame('2026-12-30', Vertrag::sole()->spaeter_bis->toDateString());
        $this->travelTo('2026-12-30 12:00');
        $this->zuEntscheiden(1);
        $this->entscheiden('spaeter', ['frist' => '2026-12-31'])->assertSessionHasErrors('allgemein');
    }

    public function test_kuendigung_bis_ins_archiv(): void
    {
        $this->entscheiden('bestaetigt', ['endet_am' => '2027-03-31'])->assertSessionHasErrors('allgemein');
        $this->entscheiden('kuendigen')->assertSessionHasNoErrors();
        $this->get($this->pfad)->assertInertia(fn (AssertableInertia $s) => $s->where('vertrag.datum', '2026-12-31')->where('vertrag.kuendigungZum', '2027-03-31'));
        $this->entscheiden('verschickt', ['verschickt_am' => '2026-12-02'])->assertSessionHasErrors('verschickt_am');
        $this->entscheiden('verschickt', ['verschickt_am' => '2026-12-01', 'kuendigung_zum' => '2027-03-31'])->assertSessionHasNoErrors();
        $this->get('/termine')->assertInertia(fn (AssertableInertia $s) => $s->has('warten', 1)->has('monate', 0));
        $this->entscheiden('bestaetigt')->assertSessionHasErrors('endet_am');
        $this->entscheiden('bestaetigt', ['endet_am' => '2027-03-31'])->assertSessionHasNoErrors();

        $this->travelTo('2027-03-31 12:00');
        $this->get('/')->assertInertia(fn (AssertableInertia $s) => $s->where('anzahl', 1));
        $this->travelTo('2027-04-01 12:00');
        $this->get('/')->assertInertia(fn (AssertableInertia $s) => $s->where('anzahl', 0));
        $this->get('/vertraege')->assertInertia(fn (AssertableInertia $s) => $s->where('vertraege.0.archiv', true));
        $this->entscheiden('zuruecknehmen')->assertSessionHasNoErrors();
        $this->assertSame([Stand::Laufend, null], [Vertrag::sole()->stand, Vertrag::sole()->endet_am]);
    }

    public function test_verpasste_kuendigung_faellt_auf(): void
    {
        $this->entscheiden('kuendigen');
        $this->travelTo('2027-01-01 12:00');
        $this->get('/')->assertInertia(fn (AssertableInertia $s) => $s->has('kuendigungen', 1)->where('kuendigungen.0.status', 'Frist verpasst?'));
    }

    public function test_geaenderte_angaben_verschieben_die_geplante_kuendigung(): void
    {
        $this->entscheiden('kuendigen');
        $this->put($this->pfad, $this->angaben(['frist_wert' => 1]))->assertSessionHasNoErrors();
        $this->assertSame('2027-02-28', Vertrag::sole()->kuendigung_frist->toDateString());
    }

    public function test_verlauf_nennt_person_und_preise(): void
    {
        $this->put($this->pfad, $this->angaben(['betrag' => '68,50', 'frist_einheit' => 'wochen', 'frist_wert' => 6]));
        $this->put($this->pfad, $this->angaben(['betrag' => '68,50', 'frist_einheit' => 'wochen', 'frist_wert' => 6]));
        $this->get($this->pfad)->assertInertia(fn (AssertableInertia $s) => $s->has('vertrag.verlauf', 2)
            ->where('vertrag.verlauf.0.text', "Geändert: Kündigungsfrist, Preis von 61,00\u{a0}€ im Jahr auf 68,50\u{a0}€ im Jahr")
            ->where('vertrag.verlauf.0.wann', '01.12.2026, Kim')->where('vertrag.verlauf.1.text', 'Angelegt'));
    }

    public function test_termine_nach_monaten(): void
    {
        $this->post('/vertraege', $this->angaben(['name' => 'Geschenkabo', 'danach' => 'endet', 'beginn' => '2026-03-01']));
        $this->get('/termine')->assertInertia(fn (AssertableInertia $s) => $s->has('monate', 2)
            ->where('monate.0.titel', 'Dezember 2026')->where('monate.1.titel', 'Februar 2027')->where('monate.1.vertraege.0.titel', 'Endet am 28.02.2027'));
    }
}
