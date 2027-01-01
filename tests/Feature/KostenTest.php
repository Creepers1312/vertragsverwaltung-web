<?php

namespace Tests\Feature;

use App\Enums\Rolle;
use App\Models\Mandant;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class KostenTest extends TestCase
{
    private User $kim;

    private User $noa;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2027-01-15 12:00');
        $haushalt = Mandant::create(['name' => 'Muster']);
        $this->kim = $this->person($haushalt, Rolle::Verwalter, ['name' => 'Kim']);
        $this->noa = $this->person($haushalt, angaben: ['name' => 'Noa']);
        config(['database.anwendung' => ['rolle' => 'vv_test_app', 'passwort' => 'x']]);
        $this->artisan('app:datenbankrolle')->assertSuccessful();
        DB::statement('SET ROLE vv_test_app');
        $this->actingAs($this->kim);
    }

    private function vertrag(string $name, string $betrag, int $zahlung, array $mehr = []): string
    {
        return parse_url($this->post('/vertraege', $mehr + ['name' => $name, 'art' => 'abo', 'privat' => false, 'betrag' => $betrag, 'zahlung_monate' => $zahlung,
            'frist_einheit' => 'monate', 'stichtag' => 'tag'])->assertSessionHasNoErrors()->headers->get('Location'), PHP_URL_PATH);
    }

    private function kosten(): array
    {
        $daten = [];
        $this->get('/kosten')->assertOk()->assertInertia(function (AssertableInertia $s) use (&$daten) {
            $daten = $s->toArray()['props'];
        });

        return $daten;
    }

    /** Beträge mit geschütztem Leerzeichen lesbar vergleichen */
    private function text(string $betrag): string
    {
        return str_replace("\u{a0}", ' ', $betrag);
    }

    public function test_schnitt_und_verteilung(): void
    {
        $this->assertSame([], $this->kosten()['arten']);
        $this->vertrag('Musik', '10', 1);
        $this->vertrag('Haftpflicht', '120', 12, ['art' => 'versicherung']);
        $this->vertrag('Hausrat', '60', 3, ['art' => 'versicherung']);
        $this->vertrag('Einmalig', '500', 0);
        $this->vertrag('Ohne', '', 1);
        $k = $this->kosten();
        $this->assertSame(['40,00 €', '480,00 €'], [$this->text($k['monat']), $this->text($k['jahr'])]);
        $this->assertSame([['Versicherung', 2, 75], ['Abo', 1, 25]], array_map(fn ($a) => [$a['titel'], $a['anzahl'], $a['anteil']], $k['arten']));
        $this->assertSame(['Ohne'], array_column($k['ohneBetrag'], 'name'));
        $this->assertSame(['Haftpflicht', 'Hausrat'], $k['ohneMonat']);
    }

    public function test_vorschau_trifft_die_zahlungsmonate(): void
    {
        $this->vertrag('Jahresbeitrag', '120', 12, ['beginn' => '2019-04-01']);
        $this->vertrag('Quartal', '30', 3, ['beginn' => '2026-11-30']);
        $this->vertrag('Endet', '5', 1, ['beginn' => '2026-06-10', 'laufzeit_monate' => 9, 'danach' => 'endet']);
        $v = $this->kosten()['vorschau'];
        $summen = array_map(fn ($m) => $this->text($m['summe']), $v);
        $this->assertSame(['Januar 2027', 'Dezember 2027'], [$v[0]['titel'], $v[11]['titel']]);
        // Letzter Tag 09.03.2027, im März wird nichts mehr fällig
        $this->assertSame(['5,00 €', '35,00 €', '0,00 €', '120,00 €', '30,00 €', '0,00 €', '0,00 €', '30,00 €', '0,00 €', '0,00 €', '30,00 €', '0,00 €'], $summen);
        $this->assertSame(['Jahresbeitrag 120,00 €'], array_map($this->text(...), $v[3]['besondere']));
    }

    public function test_private_und_fremde_vertraege_fehlen(): void
    {
        $this->actingAs($this->noa);
        $this->vertrag('Geheim', '99', 1, ['privat' => true]);
        $fremd = $this->person(Mandant::create(['name' => 'Fremd']), Rolle::Verwalter);
        foreach ([$this->kim, $fremd] as $andere) {
            $this->actingAs($andere);
            $this->assertSame([], $this->kosten()['arten']);
            $this->assertStringNotContainsString('Geheim', $this->get('/vertraege/tabelle')->assertOk()->getContent());
        }
        $this->assertStringContainsString('Geheim', $this->actingAs($this->noa)->get('/vertraege/tabelle')->getContent());
    }

    public function test_tabelle_ist_lesbar_und_ungefaehrlich(): void
    {
        $this->vertrag('=HYPERLINK("http://boese.test")', '1234,50', 12, ['anbieter' => 'Müller; Söhne', 'notizen' => "Zeile 1\n\"Zeile 2\"", 'kundennummer' => '+49',
            'beginn' => '2019-04-01', 'laufzeit_monate' => 12, 'danach' => 'verlaengert', 'verlaengerung_monate' => 12, 'frist_wert' => 3]);
        $antwort = $this->get('/vertraege/tabelle')->assertOk()->assertHeader('Content-Type', 'text/csv; charset=UTF-8')
            ->assertHeader('Content-Disposition', 'attachment; filename="vertraege-2027-01-15.csv"');
        $inhalt = $antwort->getContent();
        $this->assertStringStartsWith("\u{FEFF}Name;Art;", $inhalt);
        file_put_contents($ort = tempnam(sys_get_temp_dir(), 'vv'), substr($inhalt, 3));
        $datei = fopen($ort, 'r');
        $kopf = fgetcsv($datei, null, ';', '"', '');
        $z = array_combine($kopf, fgetcsv($datei, null, ';', '"', ''));
        $this->assertFalse(fgetcsv($datei, null, ';', '"', ''));
        $this->assertSame(["'=HYPERLINK(\"http://boese.test\")", "'+49", 'Müller; Söhne', "Zeile 1\n\"Zeile 2\"", '1234,50', '102,88', '3 Monate', '31.12.2027'],
            [$z['Name'], $z['Kundennummer'], $z['Anbieter'], $z['Notizen'], $z['Betrag in Euro'], $z['Im Monatsschnitt in Euro'], $z['Kündigungsfrist'], $z['Kündigen bis']]);
    }

    public function test_warnung_wenn_die_sicherung_ausbleibt(): void
    {
        $fehlt = fn (bool $soll) => $this->get('/')->assertInertia(fn (AssertableInertia $s) => $s->where('sicherungFehlt', $soll));
        $this->travel(5)->days();
        $fehlt(false);
        config(['app.sicherung_tage' => 30]);
        $fehlt(true);
        DB::table('sicherungen')->insert(['fertig_am' => now()->subHours(20)]);
        $fehlt(false);
        $this->get('/einstellungen/haushalt')->assertInertia(fn (AssertableInertia $s) => $s->where('sicherung', 'Zuletzt am 19.01.2027 um 17:00 Uhr'));
        $this->travel(2)->days();
        $fehlt(true);
        $this->actingAs($this->noa)->get('/einstellungen/haushalt')->assertInertia(fn (AssertableInertia $s) => $s->where('sicherung', null));
        $fehlt(false);
    }
}
