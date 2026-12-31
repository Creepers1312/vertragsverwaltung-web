<?php

namespace Tests\Feature;

use App\Models\Mandant;
use App\Models\User;
use App\Notifications\PasswortZuruecksetzen;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class ZugangTest extends TestCase
{
    public function test_ohne_anmeldung_geht_es_zur_anmeldeseite(): void
    {
        $this->get('/')->assertRedirect('/anmelden');
        $this->get('/einstellungen')->assertRedirect('/anmelden');
        $this->get('/anmelden')->assertOk()->assertHeader('Content-Security-Policy')
            ->assertInertia(fn (AssertableInertia $s) => $s->component('Zugang/Anmelden')->where('ich', null)->where('haushalt', null));
    }

    public function test_anmelden_unabhaengig_von_gross_und_kleinschreibung(): void
    {
        $user = $this->person(Mandant::create(['name' => 'Muster']), angaben: ['email' => 'Kim@Example.test']);

        $this->post('/anmelden', ['email' => 'KIM@example.test', 'password' => 'password'])->assertRedirect('/');
        $this->assertAuthenticatedAs($user);
        $this->get('/')->assertInertia(fn (AssertableInertia $s) => $s->component('Uebersicht')->where('haushalt.name', 'Muster')->missing('ich.password'));

        $this->post('/abmelden')->assertRedirect('/anmelden');
        $this->assertGuest();
    }

    public function test_anmeldung_bremst_nach_fuenf_fehlversuchen(): void
    {
        $this->person(Mandant::create(['name' => 'Muster']), angaben: ['email' => 'kim@example.test']);
        foreach (range(1, 5) as $_) {
            $this->post('/anmelden', ['email' => 'kim@example.test', 'password' => 'falsch'])->assertSessionHasErrors('email');
        }

        $this->post('/anmelden', ['email' => 'kim@example.test', 'password' => 'password'])->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_konto_ist_auch_gegen_verteiltes_raten_gebremst(): void
    {
        $this->person(Mandant::create(['name' => 'Muster']), angaben: ['email' => 'kim@example.test']);
        RateLimiter::increment('anmeldung-konto:'.hash('sha256', 'kim@example.test'), 3600, 99);
        $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.1'])->post('/anmelden', ['email' => 'kim@example.test', 'password' => 'falsch']);

        $this->withServerVariables(['REMOTE_ADDR' => '10.0.1.1'])->post('/anmelden', ['email' => 'kim@example.test', 'password' => 'password'])->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_https_wird_dauerhaft_verlangt(): void
    {
        $this->get('/anmelden')->assertHeaderMissing('Strict-Transport-Security');
        config(['app.url' => 'https://vertraege.example.test']);
        $this->get('/anmelden')->assertHeader('Strict-Transport-Security');
    }

    public function test_ohne_mitgliedschaft_kein_zugang(): void
    {
        $this->actingAs(User::factory()->create())->get('/')->assertRedirect('/anmelden');
        $this->assertGuest();
    }

    public function test_passwort_zuruecksetzen(): void
    {
        Notification::fake();
        $user = $this->person(Mandant::create(['name' => 'Muster']), angaben: ['email' => 'kim@example.test']);

        $bekannt = $this->post('/passwort-vergessen', ['email' => 'kim@example.test'])->assertSessionHasNoErrors();
        $meldung = session('meldung');
        $this->post('/passwort-vergessen', ['email' => 'niemand@example.test'])->assertSessionHasNoErrors()->assertSessionHas('meldung', $meldung);

        $link = null;
        Notification::assertSentTo($user, PasswortZuruecksetzen::class, function ($n) use ($user, &$link) {
            $link = $n->toMail($user)->actionUrl;

            return true;
        });
        $token = basename(parse_url($link, PHP_URL_PATH));
        $daten = ['token' => $token, 'email' => 'kim@example.test', 'password' => 'neues-passwort', 'password_confirmation' => 'neues-passwort'];
        $this->post('/passwort-neu', [...$daten, 'password' => 'kurz', 'password_confirmation' => 'kurz'])->assertSessionHasErrors('password');
        $this->post('/passwort-neu', $daten)->assertRedirect('/anmelden');
        $this->assertTrue(Hash::check('neues-passwort', $user->refresh()->password));
        $this->post('/passwort-neu', $daten)->assertSessionHasErrors('email');
    }

    public function test_eigenes_konto_aendern(): void
    {
        $user = $this->person(Mandant::create(['name' => 'Muster']));
        $this->actingAs($user);

        $this->put('/einstellungen/profil', ['name' => 'Kim Neu'])->assertSessionHasNoErrors();
        $this->put('/einstellungen/darstellung', ['darstellung' => 'hell'])->assertSessionHasNoErrors();
        $this->put('/einstellungen/darstellung', ['darstellung' => 'bunt'])->assertSessionHasErrors('darstellung');
        $neu = ['password' => 'neues-passwort', 'password_confirmation' => 'neues-passwort'];
        $this->put('/einstellungen/passwort', ['aktuell' => 'falsch', ...$neu])->assertSessionHasErrors('aktuell');
        $this->put('/einstellungen/passwort', ['aktuell' => 'password', ...$neu])->assertSessionHasNoErrors();
        $this->get('/einstellungen')->assertInertia(fn (AssertableInertia $s) => $s->component('Einstellungen/Konto'));

        $user->refresh();
        $this->assertSame(['Kim Neu', 'hell'], [$user->name, $user->darstellung]);
        $this->assertTrue(Hash::check('neues-passwort', $user->password));
    }
}
