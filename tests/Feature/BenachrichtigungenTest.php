<?php

namespace Tests\Feature;

use App\Enums\Rolle;
use App\Models\Mandant;
use App\Models\User;
use App\Notifications\EinladungGesendet;
use App\Notifications\PasswortZuruecksetzen;
use App\Support\Mailversand;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class BenachrichtigungenTest extends TestCase
{
    private const SERVER = ['host' => 'smtp.example.test', 'port' => 587, 'verschluesselung' => 'starttls', 'benutzer' => 'post@example.test',
        'passwort' => 'Geheim-4711', 'absender' => 'post@example.test', 'absendername' => 'Familie Muster', 'aktuell' => 'password'];

    private User $kim;

    private User $noa;

    private User $fremd;

    protected function setUp(): void
    {
        parent::setUp();
        $haushalt = Mandant::create(['name' => 'Muster']);
        $this->kim = $this->person($haushalt, Rolle::Verwalter, ['name' => 'Kim']);
        $this->noa = $this->person($haushalt, Rolle::Mitglied, ['name' => 'Noa']);
        $this->fremd = $this->person(Mandant::create(['name' => 'Andere']), Rolle::Verwalter, ['name' => 'Alex']);
        config(['database.anwendung' => ['rolle' => 'vv_test_app', 'passwort' => 'x']]);
        $this->artisan('app:datenbankrolle')->assertSuccessful();
        DB::statement('SET ROLE vv_test_app');
    }

    private function speichern(array $andere = [])
    {
        return $this->actingAs($this->kim)->put('/einstellungen/mailserver', $andere + self::SERVER);
    }

    public function test_nur_der_verwalter_des_ersten_haushalts_stellt_den_mailserver_ein(): void
    {
        foreach ([$this->noa, $this->fremd] as $wer) {
            $this->actingAs($wer)->get('/einstellungen/benachrichtigungen')->assertOk()->assertInertia(fn (AssertableInertia $s) => $s->missing('mailserver')->where('haushalt.betreibt', false));
            $this->get('/einstellungen/mailserver')->assertForbidden();
            $this->put('/einstellungen/mailserver', self::SERVER)->assertForbidden();
            $this->delete('/einstellungen/mailserver', ['aktuell' => 'password'])->assertForbidden();
            $this->post('/einstellungen/mailserver/test')->assertForbidden();
        }
        $this->assertDatabaseEmpty('maileinstellungen');
    }

    public function test_mailserver_gilt_sofort_und_das_passwort_bleibt_verborgen(): void
    {
        $this->speichern(['aktuell' => 'falsch'])->assertSessionHasErrors('aktuell');
        $this->assertDatabaseEmpty('maileinstellungen');
        $this->speichern()->assertSessionHasNoErrors();

        $seite = $this->get('/einstellungen/mailserver');
        $this->assertSame('smtp.example.test', $seite->inertiaProps('mailserver.host'));
        $this->assertStringNotContainsString('Geheim-4711', $seite->content());
        $this->assertStringNotContainsString('Geheim-4711', json_encode(DB::table('maileinstellungen')->get()));
        $this->assertStringNotContainsString('example.test', DB::table('protokoll')->get()->toJson());

        foreach ([new EinladungGesendet('Muster', 'Kim', 'http://localhost'), new PasswortZuruecksetzen('x')] as $nachricht) {
            $mail = $nachricht->toMail($this->kim);
            $this->assertSame([['post@example.test', 'Familie Muster'], 'anwendung'], [$mail->from, $mail->mailer]);
        }
        $weg = Mail::mailer('anwendung')->getSymfonyTransport();
        $this->assertSame(['post@example.test', 'Geheim-4711', true], [$weg->getUsername(), $weg->getPassword(), $weg->isTlsRequired()]);

        // Der Hintergrunddienst läuft weiter und muss die Änderung trotzdem bemerken
        $this->speichern(['passwort' => 'Neu-0815', 'verschluesselung' => 'tls', 'port' => 465])->assertSessionHasNoErrors();
        Mailversand::nachricht();
        $weg = Mail::mailer('anwendung')->getSymfonyTransport();
        $this->assertSame(['Neu-0815', 465, true], [$weg->getPassword(), $weg->getStream()->getPort(), $weg->getStream()->isTLS()]);
    }

    public function test_gespeichertes_passwort_geht_nicht_an_einen_anderen_server(): void
    {
        $this->speichern(['passwort' => ''])->assertSessionHasErrors('passwort');
        $this->speichern()->assertSessionHasNoErrors();
        foreach ([['host' => 'boese.example.test'], ['benutzer' => 'x'], ['verschluesselung' => 'ohne']] as $aenderung) {
            $this->speichern(['passwort' => ''] + $aenderung)->assertSessionHasErrors('passwort');
        }
        $this->speichern(['passwort' => '', 'absendername' => 'Neu'])->assertSessionHasNoErrors();
        Mailversand::nachricht();
        $this->assertSame('Geheim-4711', Mail::mailer('anwendung')->getSymfonyTransport()->getPassword());
        // Ohne Anmeldung wird es gelöscht
        $this->speichern(['passwort' => '', 'benutzer' => ''])->assertSessionHasNoErrors();
        $this->assertNull(DB::table('maileinstellungen')->value('passwort'));
    }

    public function test_ungueltige_angaben(): void
    {
        foreach (['http://smtp.example.test', 'smtp.example.test:587', 'localhost', "a\nb"] as $host) {
            $this->speichern(['host' => $host])->assertSessionHasErrors('host');
            $this->app['cache']->flush();
        }
        $this->speichern(['port' => 70000, 'verschluesselung' => 'x', 'absender' => 'keine'])->assertSessionHasErrors(['port', 'verschluesselung', 'absender']);
        $this->assertNull(session()->getOldInput('aktuell'));
        $this->assertNull(session()->getOldInput('passwort'));
    }

    public function test_env_gilt_bis_zur_ersten_aenderung(): void
    {
        config(['mail.default' => 'smtp', 'mail.from.address' => 'env@example.test', 'mail.from.name' => 'Env']);
        config(['mail.mailers.smtp' => ['host' => 'env.example.test', 'port' => 465, 'username' => 'env', 'password' => 'Env-Passwort'] + config('mail.mailers.smtp')]);
        $angaben = fn () => $this->actingAs($this->kim)->get('/einstellungen/mailserver')->assertDontSee('Env-Passwort')->inertiaProps('mailserver');
        $this->assertSame(['env.example.test', 'tls', true, false], [$angaben()['host'], $angaben()['verschluesselung'], $angaben()['hatPasswort'], $angaben()['eigene']]);
        $this->assertSame('smtp', Mailversand::nachricht()->mailer);

        // Nur der Absender ändert sich, das Passwort wird übernommen
        $this->speichern(['host' => 'env.example.test', 'port' => 465, 'verschluesselung' => 'tls', 'benutzer' => 'env', 'passwort' => ''])->assertSessionHasNoErrors();
        Mailversand::nachricht();
        $this->assertSame('Env-Passwort', Mail::mailer('anwendung')->getSymfonyTransport()->getPassword());

        // Ausschalten gilt auch gegen die .env
        $this->speichern(['host' => ''])->assertSessionHasNoErrors();
        $this->assertFalse(Mailversand::aktiv());
        $this->assertSame('log', Mailversand::nachricht()->mailer);
        $this->delete('/einstellungen/mailserver', ['aktuell' => 'falsch'])->assertSessionHasErrors('aktuell');
        $this->delete('/einstellungen/mailserver', ['aktuell' => 'password'])->assertSessionHasNoErrors();
        $this->assertSame('env.example.test', $angaben()['host']);
    }

    public function test_test_email_nennt_die_ursache(): void
    {
        $this->actingAs($this->kim)->post('/einstellungen/mailserver/test')->assertSessionHasNoErrors();
        $this->speichern(['host' => '127.0.0.2', 'port' => 1])->assertSessionHasNoErrors();
        $this->post('/einstellungen/mailserver/test')->assertSessionHasErrors('test');
        $this->assertStringContainsString('Der Mailserver ist nicht erreichbar.', session('errors')->first('test'));
        $this->assertSame(['E-Mail verschickt: Test-E-Mail.', 'Kim hat den Mailserver geändert.', 'E-Mail nicht verschickt: Test-E-Mail.'], DB::table('protokoll')->orderBy('id')->pluck('text')->all());
        $this->speichern(['host' => ''])->assertSessionHasNoErrors();
        $this->post('/einstellungen/mailserver/test')->assertSessionHasErrors('test');
    }
}
