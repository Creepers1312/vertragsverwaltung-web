<?php

namespace Tests\Feature;

use App\Enums\Rolle;
use App\Models\Icon;
use App\Models\Mandant;
use App\Models\User;
use App\Models\Vertrag;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

/** Läuft wie im Betrieb mit der eingeschränkten Datenbankrolle, damit die Zeilenregeln mit geprüft werden */
class IconTest extends TestCase
{
    private User $kim;

    private User $noa;

    private User $fremd;

    private const VERTRAG = ['name' => 'Haftpflicht', 'art' => 'versicherung', 'privat' => false, 'frist_einheit' => 'monate', 'stichtag' => 'tag', 'zahlung_monate' => 1];

    protected function setUp(): void
    {
        parent::setUp();
        $haushalt = Mandant::create(['name' => 'Muster']);
        $this->kim = $this->person($haushalt, Rolle::Verwalter, ['name' => 'Kim']);
        $this->noa = $this->person($haushalt, Rolle::Mitglied, ['name' => 'Noa']);
        $this->fremd = $this->person(Mandant::create(['name' => 'Anderer']), Rolle::Verwalter);

        config(['database.anwendung' => ['rolle' => 'vv_test_app', 'passwort' => 'x']]);
        $this->artisan('app:datenbankrolle')->assertSuccessful();
        // Gilt bis zum Zurückrollen am Ende des Tests
        DB::statement('SET ROLE vv_test_app');
    }

    /** Einfarbiges PNG, ohne die Erweiterung GD gebaut */
    private function bild(int $kante = 2): string
    {
        $teil = fn (string $art, string $inhalt) => pack('N', strlen($inhalt)).$art.$inhalt.pack('N', crc32($art.$inhalt));

        return 'data:image/png;base64,'.base64_encode("\x89PNG\r\n\x1a\n".$teil('IHDR', pack('NNCCCCC', $kante, $kante, 8, 0, 0, 0, 0))
            .$teil('IDAT', gzcompress(str_repeat("\0".str_repeat("\x80", $kante), $kante))).$teil('IEND', ''));
    }

    private function icon(User $wer, string $name = 'Logo'): int
    {
        $this->actingAs($wer)->post('/vertraege/icons', ['name' => $name, 'bild' => $this->bild()])->assertSessionHasNoErrors();

        return Icon::max('id');
    }

    private function vertrag(User $wer, array $angaben): int
    {
        return (int) basename($this->actingAs($wer)->post('/vertraege', $angaben + self::VERTRAG)->assertSessionHasNoErrors()->headers->get('Location'));
    }

    public function test_ein_icon_gilt_fuer_mehrere_vertraege(): void
    {
        $icon = $this->icon($this->kim);
        $a = $this->vertrag($this->kim, ['icon_id' => $icon]);
        $this->vertrag($this->noa, ['name' => 'Hausrat', 'icon_id' => $icon]);

        $adresse = $this->get("/vertraege/{$a}")->inertiaProps('vertrag.icon');
        $this->assertSame(base64_decode(substr($this->bild(), 22)), $this->get($adresse)->assertOk()->assertHeader('Content-Type', 'image/png')->getContent());
        $this->get('/vertraege')->assertInertia(fn (AssertableInertia $s) => $s->where('vertraege.0.icon', $adresse)->where('vertraege.1.icon', $adresse));
        $this->get('/vertraege/icons')->assertInertia(fn (AssertableInertia $s) => $s->component('Vertraege/Icons')->where('icons.0.vertraege', ['Haftpflicht', 'Hausrat']));
        $this->get("/vertraege/{$a}/bearbeiten")->assertInertia(fn (AssertableInertia $s) => $s->where('vertrag.icon_id', $icon)->has('icons', 1));

        $this->put("/vertraege/{$a}", ['icon_id' => null] + self::VERTRAG)->assertSessionHasNoErrors();
        $this->get("/vertraege/{$a}")->assertInertia(fn (AssertableInertia $s) => $s->where('vertrag.icon', null)->where('vertrag.verlauf.0.text', 'Geändert: Icon'));
    }

    public function test_aendern_behaelt_das_bild_ohne_neues(): void
    {
        $icon = $this->icon($this->kim);
        $this->actingAs($this->noa)->put("/vertraege/icons/{$icon}", ['name' => 'Neu', 'bild' => null])->assertSessionHasNoErrors();
        $this->assertSame($this->bild(), 'data:image/png;base64,'.Icon::sole()->bild);
        $alt = $this->get('/vertraege/icons')->inertiaProps('icons.0.bild');
        $this->travel(5)->seconds();
        $this->put("/vertraege/icons/{$icon}", ['name' => 'Neu', 'bild' => $this->bild(3)])->assertSessionHasNoErrors();
        $this->assertSame($this->bild(3), 'data:image/png;base64,'.Icon::sole()->bild);
        $this->assertNotSame($alt, $this->get('/vertraege/icons')->inertiaProps('icons.0.bild'), 'Der Browser muss das neue Bild laden');
    }

    public function test_loeschen_laesst_vertraege_bestehen(): void
    {
        $icon = $this->icon($this->kim);
        $a = $this->vertrag($this->kim, ['icon_id' => $icon]);
        $b = $this->vertrag($this->noa, ['name' => 'Geschenk', 'privat' => true, 'icon_id' => $icon]);

        // Von fremden privaten Verträgen verrät die Verwaltung nichts, gelöst werden sie trotzdem
        $this->actingAs($this->kim)->get('/vertraege/icons')->assertInertia(fn (AssertableInertia $s) => $s->where('icons.0.vertraege', ['Haftpflicht']))->assertDontSee('Geschenk');
        $this->delete("/vertraege/icons/{$icon}")->assertSessionHasNoErrors();
        $this->get("/vertraege/{$a}")->assertInertia(fn (AssertableInertia $s) => $s->where('vertrag.icon', null));
        $this->actingAs($this->noa)->get("/vertraege/{$b}")->assertOk();
        $this->assertNull(Vertrag::find($b)->icon_id);
    }

    public function test_fremder_haushalt_kommt_nicht_heran(): void
    {
        $icon = $this->icon($this->kim);
        $this->actingAs($this->fremd)->get('/vertraege/icons')->assertInertia(fn (AssertableInertia $s) => $s->has('icons', 0));
        $this->assertSame(0, Icon::count(), 'Auch die Datenbank zeigt fremde Icons nicht');
        $this->get("/vertraege/icons/{$icon}/bild")->assertNotFound();
        $this->put("/vertraege/icons/{$icon}", ['name' => 'X'])->assertNotFound();
        $this->delete("/vertraege/icons/{$icon}")->assertNotFound();
        $this->post('/vertraege', ['icon_id' => $icon] + self::VERTRAG)->assertSessionHasErrors('icon_id');
        $this->actingAs($this->kim)->get("/vertraege/icons/{$icon}/bild")->assertOk();
    }

    public function test_ohne_anmeldung_kein_bild(): void
    {
        $this->get('/vertraege/icons/1/bild')->assertRedirect('/anmelden');
    }

    #[TestWith([null])]
    #[TestWith([['x']])]
    #[TestWith(['kein bild'])]
    #[TestWith(['data:image/png;base64,***'])]
    #[TestWith(['data:image/svg+xml;base64,PHN2Zy8+'])]
    #[TestWith(['data:image/png;base64,PHN2ZyBvbmxvYWQ9ImFsZXJ0KDEpIi8+'])]
    #[TestWith(['data:image/png;base64,R0lGODlhAQABAAAAACwAAAAAAQABAAACAkQBADs='])]
    public function test_nur_kleine_png_bilder(mixed $bild): void
    {
        $this->actingAs($this->kim)->post('/vertraege/icons', ['name' => 'Logo', 'bild' => $bild])->assertSessionHasErrors('bild');
    }

    public function test_bild_und_name_haben_grenzen(): void
    {
        $this->actingAs($this->kim)->post('/vertraege/icons', ['name' => 'Logo', 'bild' => $this->bild(129)])->assertSessionHasErrors('bild');
        $this->post('/vertraege/icons', ['name' => str_repeat('x', 61), 'bild' => $this->bild(128)])->assertSessionHasErrors('name');
        $this->post('/vertraege/icons', ['name' => 'Logo', 'bild' => $this->bild(128)])->assertSessionHasNoErrors();
    }
}
