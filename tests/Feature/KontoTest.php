<?php

namespace Tests\Feature;

use App\Models\Mandant;
use App\Models\User;
use App\Notifications\EmailBestaetigen;
use App\Notifications\EmailGeaendert;
use App\Support\Geraete;
use App\Support\Mailversand;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class KontoTest extends TestCase
{
    private const FIREFOX = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64; rv:140.0) Gecko/20100101 Firefox/140.0';

    private const IPHONE = 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_0 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.0 Mobile/15E148 Safari/604.1';

    private User $kim;

    private User $fremd;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        $this->kim = $this->person(Mandant::create(['name' => 'Muster']), angaben: ['name' => 'Kim', 'email' => 'kim@example.test']);
        $this->fremd = $this->person(Mandant::create(['name' => 'Andere']), angaben: ['email' => 'fremd@example.test']);
    }

    /** Eine neue Sitzung wie auf einem anderen Gerät */
    private function anderesGeraet(string $browser, ?string $merker = null): static
    {
        $this->flushSession();
        session()->setId(null);
        Auth::forgetGuards();
        Cookie::flushQueuedCookies();
        $this->defaultCookies = [];

        return $this->withHeader('User-Agent', $browser)->withCookies($merker ? [Auth::guard()->getRecallerName() => $merker] : []);
    }

    /** Meldet Kim an, auf Wunsch mit „Angemeldet bleiben“, und gibt das Cookie dafür zurück */
    private function anmelden(string $browser, bool $merken = false): ?string
    {
        return $this->anderesGeraet($browser)->post('/anmelden', ['email' => 'kim@example.test', 'password' => 'password', 'merken' => $merken])
            ->assertRedirect('/')->getCookie(Auth::guard()->getRecallerName())?->getValue();
    }

    private function link(string $email): string
    {
        $link = null;
        Notification::assertSentOnDemand(EmailBestaetigen::class, function ($n, $wege, AnonymousNotifiable $an) use ($email, &$link) {
            $link = $an->routes['mail'] === $email ? parse_url($n->toMail($an)->actionUrl, PHP_URL_PATH) : $link;

            return $link !== null;
        });

        return $link;
    }

    public function test_neue_adresse_gilt_erst_nach_der_bestaetigung(): void
    {
        config(['mail.default' => 'array']);
        Password::createToken($this->kim);
        $this->actingAs($this->kim);
        $this->put('/einstellungen/email', ['email' => 'neu@example.test', 'aktuell' => 'falsch'])->assertSessionHasErrors('aktuell');
        $this->put('/einstellungen/email', ['email' => 'Kim@example.test', 'aktuell' => 'password'])->assertSessionHasErrors('email');
        $this->put('/einstellungen/email', ['email' => 'FREMD@example.test', 'aktuell' => 'password'])->assertSessionHasErrors('email');
        Notification::assertNothingSent();

        $this->put('/einstellungen/email', ['email' => 'Neu@Example.test', 'aktuell' => 'password'])->assertSessionHasNoErrors();
        $this->assertSame('kim@example.test', $this->kim->refresh()->email);
        $this->get('/einstellungen')->assertInertia(fn (AssertableInertia $s) => $s->where('emailNeu.email', 'neu@example.test')->where('ich.email', 'kim@example.test'));

        // Der Link geht auch ohne Anmeldung, das Öffnen allein ändert nichts
        $link = $this->link('neu@example.test');
        $this->assertStringNotContainsString(basename($link), json_encode(DB::table('users')->get()));
        $this->post('/abmelden');
        $this->get($link)->assertInertia(fn (AssertableInertia $s) => $s->component('Zugang/Email')->where('email', 'neu@example.test'));
        $this->assertSame('kim@example.test', $this->kim->refresh()->email);
        $this->post($link)->assertRedirect('/anmelden')->assertSessionHas('meldung');
        $this->assertSame('neu@example.test', $this->kim->refresh()->email);
        $this->assertDatabaseCount('password_reset_tokens', 0);
        Notification::assertSentOnDemand(EmailGeaendert::class, fn ($n, $wege, $an) => $an->routes['mail'] === 'kim@example.test');

        $this->get($link)->assertInertia(fn (AssertableInertia $s) => $s->where('email', null));
        $this->post($link)->assertSessionHasErrors('allgemein');
        $this->post('/anmelden', ['email' => 'kim@example.test', 'password' => 'password'])->assertSessionHasErrors('email');
        $this->post('/anmelden', ['email' => 'neu@example.test', 'password' => 'password'])->assertRedirect('/');

        $protokoll = DB::table('protokoll')->pluck('text')->implode(' ');
        $this->assertStringContainsString('Kim hat die eigene E-Mail-Adresse geändert.', $protokoll);
        $this->assertStringNotContainsString('@example.test', $protokoll);
    }

    public function test_offener_link_verfaellt(): void
    {
        config(['mail.default' => 'array']);
        $this->actingAs($this->kim);
        $neuePasswort = ['aktuell' => 'password', 'password' => 'neues-passwort', 'password_confirmation' => 'neues-passwort'];
        $faelle = [
            'a@example.test' => fn () => $this->delete('/einstellungen/email'),
            'b@example.test' => fn () => $this->travel(25)->hours(),
            // Inzwischen hat jemand anderes diese Adresse
            'c@example.test' => fn () => User::factory()->create(['email' => 'c@example.test']),
            'd@example.test' => fn () => $this->put('/einstellungen/passwort', $neuePasswort)->assertSessionHasNoErrors(),
        ];
        foreach ($faelle as $email => $danach) {
            $this->put('/einstellungen/email', ['email' => $email, 'aktuell' => 'password'])->assertSessionHasNoErrors();
            $link = $this->link($email);
            $danach();
            $this->post($link)->assertSessionHasErrors('allgemein');
            $this->assertSame('kim@example.test', $this->kim->refresh()->email, $email);
        }
    }

    public function test_ohne_mailserver_gilt_die_adresse_sofort(): void
    {
        config(['mail.default' => 'log']);
        $this->actingAs($this->kim)->put('/einstellungen/email', ['email' => 'neu@example.test', 'aktuell' => 'password'])->assertSessionHasNoErrors();
        $this->assertSame('neu@example.test', $this->kim->refresh()->email);
    }

    public function test_mailserver_aus_der_anwendung_gilt(): void
    {
        config(['mail.default' => 'log']);
        Mailversand::speichern(['host' => 'mail.example.test', 'port' => 587, 'verschluesselung' => 'starttls', 'benutzer' => null, 'absender' => 'vertraege@example.test', 'absendername' => 'Muster'], null);
        $this->actingAs($this->kim)->put('/einstellungen/email', ['email' => 'neu@example.test', 'aktuell' => 'password'])->assertSessionHasNoErrors();
        $this->assertSame('kim@example.test', $this->kim->refresh()->email);
        foreach ([new EmailBestaetigen('Kim', 'https://example.test'), new EmailGeaendert('Kim')] as $n) {
            $this->assertSame(['vertraege@example.test', 'Muster'], $n->toMail(new AnonymousNotifiable)->from);
        }
    }

    public function test_geraete_ansehen_und_einzeln_abmelden(): void
    {
        $handy = $this->anmelden(self::IPHONE, merken: true);
        $tablet = $this->anmelden('Mozilla/5.0 (Linux; Android 15) AppleWebKit/537.36 Chrome/140.0 Safari/537.36', merken: true);
        $this->assertNull($this->anmelden(self::FIREFOX));
        $this->assertStringNotContainsString(explode('|', $handy)[1], json_encode(DB::table('geraete')->get()), 'Der Schlüssel steht nur als Prüfsumme in der Datenbank');

        $this->get('/einstellungen')->assertInertia(function (AssertableInertia $s) use (&$geraete) {
            $geraete = collect($s->toArray()['props']['geraete'])->keyBy('name');
        });
        $this->assertSame('Firefox auf Windows', $geraete->keys()->first(), 'Dieses Gerät steht oben');
        $this->assertEqualsCanonicalizing(['Firefox auf Windows', 'Safari auf iPhone', 'Chrome auf Android'], $geraete->keys()->all());
        $this->assertSame([true, false, false, true], [$geraete['Firefox auf Windows']['dieses'], $geraete['Firefox auf Windows']['gemerkt'], $geraete['Safari auf iPhone']['dieses'], $geraete['Safari auf iPhone']['gemerkt']]);

        $this->delete("/einstellungen/geraete/{$geraete['Safari auf iPhone']['id']}")->assertSessionHasNoErrors();
        $this->get('/')->assertOk();

        // Abgemeldet trotz „Angemeldet bleiben“, das andere Gerät bleibt es
        $this->anderesGeraet(self::IPHONE, $handy)->get('/')->assertRedirect('/anmelden');
        $this->anderesGeraet('Chrome/140.0 Android', $tablet)->get('/')->assertOk();
        $this->assertDatabaseCount('geraete', 2);

        // Abmelden betrifft nur das eigene Gerät
        $this->post('/abmelden');
        $this->assertDatabaseCount('geraete', 1);
        $this->anderesGeraet('Chrome/140.0 Android', $tablet)->get('/')->assertRedirect('/anmelden');
    }

    public function test_laufende_sitzung_endet_mit_dem_geraet(): void
    {
        $this->anmelden(self::FIREFOX);
        $this->get('/')->assertOk();
        DB::table('geraete')->delete();
        Auth::forgetGuards();
        $this->get('/vertraege')->assertRedirect('/anmelden')->assertSessionHasErrors('allgemein');
        $this->assertGuest();
        $this->assertDatabaseCount('geraete', 0);
    }

    public function test_fremde_geraete_sind_tabu(): void
    {
        $this->actingAs($this->fremd)->get('/einstellungen');
        $nummer = $this->fremd->geraete()->value('id');
        $this->anderesGeraet(self::FIREFOX)->actingAs($this->kim);
        $this->get('/einstellungen')->assertInertia(fn (AssertableInertia $s) => $s->has('geraete', 1));
        $this->delete("/einstellungen/geraete/{$nummer}")->assertNotFound();
        $this->delete('/einstellungen/geraete')->assertSessionHasNoErrors();
        $this->assertDatabaseHas('geraete', ['id' => $nummer]);
    }

    public function test_alle_anderen_abmelden(): void
    {
        $handy = $this->anmelden(self::IPHONE, merken: true);
        $this->anmelden(self::FIREFOX);
        $this->delete('/einstellungen/geraete')->assertSessionHasNoErrors();
        $this->get('/')->assertOk();
        $this->anderesGeraet(self::IPHONE, $handy)->get('/')->assertRedirect('/anmelden');
    }

    public function test_neues_passwort_behaelt_nur_dieses_geraet(): void
    {
        $handy = $this->anmelden(self::IPHONE, merken: true);
        $alt = $this->anmelden(self::FIREFOX, merken: true);
        $neu = $this->put('/einstellungen/passwort', ['aktuell' => 'password', 'password' => 'neues-passwort', 'password_confirmation' => 'neues-passwort'])
            ->assertSessionHasNoErrors()->getCookie(Auth::guard()->getRecallerName())->getValue();
        $this->get('/')->assertOk();

        $this->anderesGeraet(self::IPHONE, $handy)->get('/')->assertRedirect('/anmelden');
        $this->anderesGeraet(self::FIREFOX, $alt)->get('/')->assertRedirect('/anmelden');
        $this->anderesGeraet(self::FIREFOX, $neu)->get('/')->assertOk();
    }

    public function test_passwort_ueber_link_meldet_alle_ab(): void
    {
        $handy = $this->anmelden(self::IPHONE, merken: true);
        $token = Password::createToken($this->kim);
        $this->anderesGeraet(self::FIREFOX)->post('/passwort-neu', ['token' => $token, 'email' => 'kim@example.test', 'password' => 'neues-passwort', 'password_confirmation' => 'neues-passwort'])->assertRedirect('/anmelden');
        $this->assertDatabaseCount('geraete', 0);
        $this->anderesGeraet(self::IPHONE, $handy)->get('/')->assertRedirect('/anmelden');
    }

    public function test_aufraeumen(): void
    {
        $handy = $this->anmelden(self::IPHONE, merken: true);
        $this->anmelden(self::FIREFOX);
        Geraete::aufraeumen();
        $this->assertDatabaseCount('geraete', 2);

        $this->travel(1)->days();
        Geraete::aufraeumen();
        $this->assertSame(['Safari auf iPhone'], DB::table('geraete')->pluck('name')->all());

        $this->travel(400)->days();
        $this->anderesGeraet(self::IPHONE, $handy)->get('/')->assertRedirect('/anmelden');
        Geraete::aufraeumen();
        $this->assertDatabaseCount('geraete', 0);
    }
}
