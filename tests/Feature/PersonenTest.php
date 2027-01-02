<?php

namespace Tests\Feature;

use App\Enums\Rolle;
use App\Models\Einladung;
use App\Models\Mandant;
use App\Models\User;
use App\Notifications\EinladungGesendet;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class PersonenTest extends TestCase
{
    private Mandant $haushalt;

    private User $verwalter;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        $this->haushalt = Mandant::create(['name' => 'Muster']);
        $this->verwalter = $this->person($this->haushalt, Rolle::Verwalter);
    }

    public function test_einrichten_gibt_link_aus_und_laeuft_nur_einmal(): void
    {
        $this->artisan('app:einrichten', ['haushalt' => 'Zweiter', 'email' => 'x@example.test'])->assertFailed();

        $this->haushalt->delete();
        $this->artisan('app:einrichten', ['haushalt' => 'Neu', 'email' => 'x@example.test'])
            ->expectsOutputToContain('http://localhost/einladung/')->assertSuccessful();
        $this->assertSame(Rolle::Verwalter, Einladung::sole()->rolle);
    }

    public function test_einladen_und_annehmen(): void
    {
        $this->actingAs($this->verwalter)->post('/personen/einladungen', ['email' => 'Noa@Example.test', 'rolle' => 'mitglied'])->assertSessionHasNoErrors();
        $link = session('einladungslink');
        Notification::assertSentOnDemand(EinladungGesendet::class);
        $this->assertStringNotContainsString(basename($link), Einladung::sole()->toJson().Einladung::sole()->token_hash);
        $this->post('/abmelden');

        $this->get($link)->assertInertia(fn (AssertableInertia $s) => $s->where('email', 'noa@example.test')->where('kontoVorhanden', false));
        $this->post($link, ['name' => 'Noa', 'password' => 'kurz', 'password_confirmation' => 'kurz'])->assertSessionHasErrors('password');
        $daten = ['name' => 'Noa', 'password' => 'langes-passwort', 'password_confirmation' => 'langes-passwort'];
        $this->post($link, $daten)->assertRedirect('/');

        $noa = User::where('email', 'noa@example.test')->sole();
        $this->assertAuthenticatedAs($noa);
        $this->assertSame(Rolle::Mitglied, $noa->mitgliedschaften()->sole()->rolle);

        $this->post('/abmelden');
        $this->post($link, $daten)->assertSessionHasErrors('password');
    }

    public function test_namen_schmuggeln_keine_links_in_emails(): void
    {
        $name = '[Klick](http://boese.test) ![](http://boese.test/x.png) <a href="http://boese.test">x</a>';
        $html = (string) (new EinladungGesendet($name, $name, 'http://localhost/einladung/x'))->toMail(new \stdClass)->render();

        $this->assertDoesNotMatchRegularExpression('/<[^>]*boese/', $html);
        $this->assertStringContainsString('(Klick)', $html);
    }

    public function test_einladung_uebernimmt_kein_vorhandenes_konto(): void
    {
        $fremd = $this->person(Mandant::create(['name' => 'Anderer']), angaben: ['email' => 'alex@example.test']);
        [, $link] = Einladung::ausstellen($this->haushalt, 'alex@example.test', Rolle::Mitglied);

        $this->post($link, ['name' => 'Boese', 'password' => 'neues-passwort', 'password_confirmation' => 'neues-passwort'])->assertSessionHasErrors('password');
        $this->assertTrue(Hash::check('password', $fremd->refresh()->password));
        $this->post($link, ['password' => 'password'])->assertRedirect('/');
        $this->assertSame(2, $fremd->mitgliedschaften()->count());
    }

    public function test_abgelaufene_und_erneuerte_einladungen_gelten_nicht(): void
    {
        [, $alt] = Einladung::ausstellen($this->haushalt, 'noa@example.test', Rolle::Mitglied);
        [, $neu] = Einladung::ausstellen($this->haushalt, 'noa@example.test', Rolle::Mitglied);
        $this->get($alt)->assertInertia(fn (AssertableInertia $s) => $s->where('token', null));
        $this->travel(8)->days();
        $this->get($neu)->assertInertia(fn (AssertableInertia $s) => $s->where('token', null));
    }

    public function test_mitglieder_duerfen_nicht_verwalten(): void
    {
        $mitglied = $this->person($this->haushalt);
        [$einladung] = Einladung::ausstellen($this->haushalt, 'noa@example.test', Rolle::Mitglied);
        $id = $this->verwalter->mitgliedschaften()->sole()->id;
        $this->actingAs($mitglied);

        $this->put('/haushalt', ['name' => 'X'])->assertForbidden();
        $this->post('/personen/einladungen', ['email' => 'a@example.test', 'rolle' => 'verwalter'])->assertForbidden();
        $this->delete("/personen/einladungen/{$einladung->id}")->assertForbidden();
        $this->put("/personen/{$id}", ['rolle' => 'mitglied'])->assertForbidden();
        $this->delete("/personen/{$id}")->assertForbidden();
        foreach (['haushalt', 'paperless/anbindung', 'mailserver', 'erweitert'] as $bereich) {
            $this->get("/einstellungen/{$bereich}")->assertForbidden();
        }
        foreach (['', '/benachrichtigungen', '/paperless'] as $bereich) {
            $this->get("/einstellungen{$bereich}")->assertOk()->assertInertia(fn (AssertableInertia $s) => $s->where('haushalt.verwalter', false));
        }
    }

    public function test_wer_sich_selbst_herabstuft_landet_beim_eigenen_konto(): void
    {
        $zweiter = $this->person($this->haushalt, Rolle::Verwalter)->mitgliedschaften()->sole()->id;
        $this->actingAs($this->verwalter)->from('/einstellungen/haushalt');
        $this->put("/personen/{$zweiter}", ['rolle' => 'verwalter'])->assertRedirect('/einstellungen/haushalt');
        $this->put("/personen/{$this->verwalter->mitgliedschaften()->sole()->id}", ['rolle' => 'mitglied'])->assertRedirect('/einstellungen');
        $this->get('/einstellungen/haushalt')->assertForbidden();
    }

    public function test_fremde_haushalte_sind_unerreichbar(): void
    {
        $anderer = Mandant::create(['name' => 'Anderer']);
        $id = $this->person($anderer)->mitgliedschaften()->sole()->id;
        [$einladung] = Einladung::ausstellen($anderer, 'noa@example.test', Rolle::Mitglied);
        $this->actingAs($this->verwalter);

        $this->put("/personen/{$id}", ['rolle' => 'verwalter'])->assertNotFound();
        $this->delete("/personen/{$id}")->assertNotFound();
        $this->delete('/personen/99999999999999999999')->assertNotFound();
        $this->delete("/personen/einladungen/{$einladung->id}")->assertNotFound();
        $this->get('/einstellungen/haushalt')->assertInertia(fn (AssertableInertia $s) => $s->has('personen', 1)->has('einladungen', 0));
    }

    public function test_letzter_verwalter_bleibt(): void
    {
        $id = $this->verwalter->mitgliedschaften()->sole()->id;
        $this->actingAs($this->verwalter);
        $this->put("/personen/{$id}", ['rolle' => 'mitglied'])->assertSessionHasErrors('personen');
        $this->delete("/personen/{$id}")->assertSessionHasErrors('personen');

        $this->person($this->haushalt, Rolle::Verwalter);
        $this->put("/personen/{$id}", ['rolle' => 'mitglied'])->assertSessionHasNoErrors();
        $this->put('/haushalt', ['name' => 'X'])->assertForbidden();
    }

    public function test_entfernte_person_verliert_den_zugang_sofort(): void
    {
        $mitglied = $this->person($this->haushalt);
        $this->actingAs($this->verwalter)->delete('/personen/'.$mitglied->mitgliedschaften()->sole()->id)->assertSessionHasNoErrors();
        $this->actingAs($mitglied)->get('/')->assertRedirect('/anmelden')->assertSessionHasErrors('allgemein');
    }
}
