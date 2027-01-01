<?php

namespace Tests\Feature;

use App\Enums\Rolle;
use App\Models\Einladung;
use App\Models\Mandant;
use App\Models\User;
use App\Support\ZweiterFaktor;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

class ZweiterFaktorTest extends TestCase
{
    private const ANGABEN = ['email' => 'kim@example.test', 'password' => 'password'];

    private Mandant $haushalt;

    private User $kim;

    private string $geheimnis;

    /** @var list<string> */
    private array $ersatz;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-01 12:00:10');
        $this->haushalt = Mandant::create(['name' => 'Muster']);
        $this->kim = $this->person($this->haushalt, angaben: ['email' => 'kim@example.test']);
        $this->geheimnis = ZweiterFaktor::neuesGeheimnis();
    }

    private function code(int $versatz = 0): string
    {
        return (new Google2FA)->oathTotp($this->geheimnis, intdiv(now()->getTimestamp(), 30) + $versatz);
    }

    private function einschalten(): void
    {
        $this->ersatz = ZweiterFaktor::einschalten($this->kim, $this->geheimnis, 1, 'x');
    }

    private function passwortEingeben(array $mehr = []): void
    {
        $this->post('/anmelden', self::ANGABEN + $mehr)->assertRedirect('/anmelden/code');
        $this->assertGuest();
    }

    public function test_einrichten(): void
    {
        $this->actingAs($this->kim)->get('/einstellungen/zweiter-faktor')->assertRedirect('/einstellungen');
        $this->post('/einstellungen/zweiter-faktor', ['aktuell' => 'falsch'])->assertSessionHasErrors('aktuell');
        $this->put('/einstellungen/zweiter-faktor', ['code' => '000000'])->assertSessionHasErrors('allgemein');

        $this->post('/einstellungen/zweiter-faktor', ['aktuell' => 'password'])->assertRedirect('/einstellungen/zweiter-faktor');
        $this->get('/einstellungen/zweiter-faktor')->assertInertia(function (AssertableInertia $s) {
            $this->geheimnis = str_replace(' ', '', $s->toArray()['props']['schluessel']);
            $s->where('bild', fn (string $b) => str_starts_with($b, 'data:image/svg+xml;base64,'))->missing('ersatzcodes');
        });
        $this->put('/einstellungen/zweiter-faktor', ['code' => 'abcdef'])->assertSessionHasErrors('code');
        $this->assertFalse($this->kim->refresh()->faktorAktiv(), 'Ohne richtigen Code bleibt er aus');

        DB::table('sessions')->insert(['id' => 'anderes-geraet', 'user_id' => $this->kim->id, 'payload' => '', 'last_activity' => now()->getTimestamp()]);
        $merker = $this->kim->remember_token;
        $code = $this->code();
        $this->put('/einstellungen/zweiter-faktor', ['code' => substr($code, 0, 3).' '.substr($code, 3)])->assertSessionHasNoErrors();
        $this->get('/einstellungen/zweiter-faktor')->assertInertia(fn (AssertableInertia $s) => $s->has('ersatzcodes', 8)->missing('schluessel'));
        $this->get('/einstellungen/zweiter-faktor')->assertRedirect('/einstellungen');
        $this->get('/einstellungen')->assertInertia(fn (AssertableInertia $s) => $s->where('faktor', ['seit' => '01.12.2026', 'ersatzcodes' => 8])->missing('ich.faktor_geheimnis'));

        $this->kim->refresh();
        $this->assertNotSame($merker, $this->kim->remember_token);
        $this->assertDatabaseMissing('sessions', ['id' => 'anderes-geraet']);
        $roh = (array) DB::table('users')->find($this->kim->id);
        $this->assertStringNotContainsString($this->geheimnis, json_encode($roh), 'Das Geheimnis steht nur verschlüsselt in der Datenbank');

        // Der Code vom Einrichten gilt beim Anmelden nicht noch einmal
        $this->post('/abmelden');
        $this->passwortEingeben();
        $this->post('/anmelden/code', ['code' => $code])->assertSessionHasErrors('code');
        $this->assertGuest();
    }

    public function test_passwort_allein_genuegt_nicht(): void
    {
        $this->einschalten();
        $this->passwortEingeben(['merken' => true]);
        foreach (['/', '/vertraege', '/einstellungen'] as $pfad) {
            $this->get($pfad)->assertRedirect('/anmelden');
        }
        $this->get('/anmelden/code')->assertInertia(fn (AssertableInertia $s) => $s->component('Zugang/Code')->where('ich', null)->where('haushalt', null));
        $this->post('/anmelden/code', ['code' => '12345'])->assertSessionHasErrors('code');
        $this->post('/anmelden/code', ['code' => ['1']])->assertSessionHasErrors('code');
        $this->post('/anmelden/code', ['code' => $this->code()])->assertRedirect('/einstellungen')->assertCookie(Auth::guard()->getRecallerName());
        $this->assertAuthenticatedAs($this->kim);

        // Derselbe Code ein zweites Mal, der nächste gilt wieder
        $this->post('/abmelden');
        $this->passwortEingeben();
        $this->post('/anmelden/code', ['code' => $this->code()])->assertSessionHasErrors('code');
        $this->travel(30)->seconds();
        $this->post('/anmelden/code', ['code' => $this->code()])->assertRedirect('/')->assertCookieMissing(Auth::guard()->getRecallerName());
    }

    public function test_zeitfenster(): void
    {
        foreach ([-2 => false, -1 => true, 0 => true, 1 => true, 2 => false] as $versatz => $gilt) {
            $this->assertSame($gilt, ZweiterFaktor::fenster($this->geheimnis, $this->code($versatz)) !== null, "Versatz {$versatz}");
        }
    }

    public function test_ohne_passwort_kein_code(): void
    {
        $this->einschalten();
        $this->get('/anmelden/code')->assertRedirect('/anmelden');
        $this->post('/anmelden/code', ['code' => $this->code()])->assertRedirect('/anmelden');
        $this->assertGuest();
    }

    public function test_ersatzcode_gilt_einmal(): void
    {
        $this->einschalten();
        $this->passwortEingeben();
        $this->post('/anmelden/code', ['code' => strtoupper(str_replace('-', ' ', $this->ersatz[3]))])->assertRedirect('/');
        $this->assertAuthenticatedAs($this->kim);
        $this->assertCount(7, $this->kim->refresh()->faktor_ersatz);

        $this->post('/abmelden');
        $this->passwortEingeben();
        $this->post('/anmelden/code', ['code' => $this->ersatz[3]])->assertSessionHasErrors('code');
        $this->assertGuest();
    }

    public function test_raten_wird_je_konto_gebremst(): void
    {
        $this->einschalten();
        $this->passwortEingeben();
        foreach (range(1, 5) as $i) {
            $this->withServerVariables(['REMOTE_ADDR' => "192.0.2.{$i}"])->post('/anmelden/code', ['code' => '000000'])->assertSessionHasErrors('code');
        }
        // Auch aus einer neuen Sitzung und von einer anderen Adresse
        $this->flushSession();
        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.99']);
        $this->passwortEingeben();
        $this->post('/anmelden/code', ['code' => $this->code()])->assertSessionHasErrors(['code' => 'Zu viele Versuche. Bitte in 5 Min. erneut versuchen.']);
        $this->assertGuest();
    }

    public function test_offener_schritt_verfaellt(): void
    {
        $this->einschalten();
        $this->passwortEingeben();
        $this->travel(11)->minutes();
        $this->post('/anmelden/code', ['code' => $this->code()])->assertRedirect('/anmelden');

        $this->passwortEingeben();
        $this->kim->forceFill(['password' => 'neues-passwort'])->save();
        $this->post('/anmelden/code', ['code' => $this->code()])->assertRedirect('/anmelden');
        $this->assertGuest();
    }

    public function test_einladung_umgeht_den_code_nicht(): void
    {
        $this->einschalten();
        $zweiter = Mandant::create(['name' => 'Zweiter']);
        $link = Einladung::ausstellen($zweiter, 'kim@example.test', Rolle::Mitglied)[1];
        $this->post(parse_url($link, PHP_URL_PATH), ['password' => 'password'])->assertRedirect('/anmelden/code');
        $this->assertGuest();
        $this->post('/anmelden/code', ['code' => $this->code()])->assertRedirect('/')->assertSessionHas('meldung');
        $this->assertAuthenticatedAs($this->kim);
    }

    public function test_aendern_verlangt_das_passwort(): void
    {
        $this->einschalten();
        $this->actingAs($this->kim->refresh());
        $this->post('/einstellungen/zweiter-faktor/ersatzcodes', ['aktuell' => 'falsch'])->assertSessionHasErrors('aktuell');
        $this->delete('/einstellungen/zweiter-faktor', ['aktuell' => 'falsch'])->assertSessionHasErrors('aktuell');
        $this->delete('/einstellungen/zweiter-faktor')->assertSessionHasErrors('aktuell');
        $this->assertTrue($this->kim->refresh()->faktorAktiv());

        // Erneutes Einrichten kann den bestehenden Faktor nicht ersetzen
        $this->post('/einstellungen/zweiter-faktor', ['aktuell' => 'password'])->assertRedirect('/einstellungen');

        $this->post('/einstellungen/zweiter-faktor/ersatzcodes', ['aktuell' => 'password'])->assertRedirect('/einstellungen/zweiter-faktor');
        $this->assertFalse(ZweiterFaktor::einloesen($this->kim, $this->ersatz[0]), 'Alte Ersatzcodes gelten nicht mehr');

        $this->delete('/einstellungen/zweiter-faktor', ['aktuell' => 'password'])->assertSessionHasNoErrors();
        $this->assertFalse($this->kim->refresh()->faktorAktiv());
        $this->post('/abmelden');
        $this->post('/anmelden', self::ANGABEN)->assertRedirect('/');
    }

    public function test_ausschalten_auf_dem_server(): void
    {
        $this->artisan('app:faktor-aus', ['email' => 'kim@example.test'])->assertFailed();
        $this->artisan('app:faktor-aus', ['email' => 'niemand@example.test'])->assertFailed();
        $this->einschalten();
        // Auch wenn das Geheimnis nicht mehr lesbar ist
        DB::table('users')->where('id', $this->kim->id)->update(['faktor_geheimnis' => 'unlesbar']);
        $this->artisan('app:faktor-aus', ['email' => 'KIM@example.test'])->assertSuccessful();
        $this->post('/anmelden', self::ANGABEN)->assertRedirect('/');
    }
}
