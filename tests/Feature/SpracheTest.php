<?php

namespace Tests\Feature;

use App\Enums\Bereich;
use App\Enums\Danach;
use App\Enums\Dokumentrolle;
use App\Enums\Rolle;
use App\Enums\Stichtag;
use App\Enums\Vertragsart;
use App\Models\Mandant;
use App\Models\User;
use App\Notifications\EmailBestaetigen;
use App\Notifications\Vertragserinnerung;
use App\Support\Protokoll;
use App\Support\Satz;
use App\Support\Sprache;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia;
use PhpParser\Node;
use PhpParser\NodeFinder;
use PhpParser\ParserFactory;
use Tests\TestCase;

class SpracheTest extends TestCase
{
    /** An welcher Stelle diese Aufrufe einen deutschen Text bekommen */
    private const AUFRUFE = ['__' => [0], 'satz' => [0], 'text' => [0], 'festhalten' => [0], 'schreiben' => [1], 'konto' => [2], 'anzahl' => [1, 2]];

    /** Texte aus Laravel selbst */
    private const LARAVEL = ['All rights reserved.', 'Hello!', 'Regards,',
        "If you're having trouble clicking the \":actionText\" button, copy and paste the URL below\ninto your web browser:"];

    private const VERTRAG = ['name' => 'Haftpflicht', 'art' => 'versicherung', 'privat' => false, 'beginn' => '2019-04-01', 'laufzeit_monate' => 12,
        'danach' => 'verlaengert', 'verlaengerung_monate' => 12, 'frist_wert' => 3, 'frist_einheit' => 'monate', 'stichtag' => 'tag', 'zahlung_monate' => 12];

    private Mandant $haushalt;

    private User $kim;

    private User $noa;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-10-01 08:00');
        $this->haushalt = Mandant::create(['name' => 'Muster']);
        $this->kim = $this->person($this->haushalt, Rolle::Verwalter, ['name' => 'Kim', 'sprache' => 'en']);
        $this->noa = $this->person($this->haushalt, angaben: ['name' => 'Noa']);
    }

    /** @return list<string> */
    private static function texteInPhp(string $code): array
    {
        $texte = function (?Node $n) use (&$texte): array {
            return match (true) {
                $n instanceof Node\Scalar\String_ => [$n->value],
                $n instanceof Node\Expr\Ternary => [...$texte($n->if), ...$texte($n->else)],
                default => [],
            };
        };
        $gefunden = [];
        $baum = (new ParserFactory)->createForHostVersion()->parse($code);
        foreach ((new NodeFinder)->find($baum, fn (Node $n) => $n instanceof Node\Expr\FuncCall || $n instanceof Node\Expr\MethodCall || $n instanceof Node\Expr\StaticCall) as $aufruf) {
            $name = $aufruf->name instanceof Node\Name || $aufruf->name instanceof Node\Identifier ? $aufruf->name->toString() : '';
            foreach (self::AUFRUFE[$name] ?? [] as $stelle) {
                array_push($gefunden, ...$texte($aufruf->args[$stelle]->value ?? null));
            }
        }

        return $gefunden;
    }

    /** @return list<string> */
    private static function texteInVue(string $code): array
    {
        $text = "'(?:[^'\\\\]|\\\\.)*'";
        preg_match_all("/(?<![\\w$.])\\$?t\\(\\s*(?:[^'()]*(?:'\\w+'[^'()]*)?\\?\\s*({$text})\\s*:\\s*)?({$text})/u", $code, $treffer);

        return array_map(fn (string $t) => stripslashes(substr($t, 1, -1)), array_filter([...$treffer[1], ...$treffer[2]]));
    }

    private static function platzhalter(string $text): array
    {
        preg_match_all('/:[a-z]+/', $text, $treffer);

        return Arr::sort($treffer[0]);
    }

    public function test_jeder_text_ist_in_jede_sprache_uebersetzt(): void
    {
        $texte = self::LARAVEL;
        foreach (File::allFiles(app_path()) as $datei) {
            array_push($texte, ...self::texteInPhp($datei->getContents()));
        }
        array_push($texte, ...self::texteInPhp(File::get(base_path('bootstrap/app.php'))));
        foreach (File::allFiles(resource_path('js')) as $datei) {
            array_push($texte, ...self::texteInVue($datei->getContents()));
        }
        foreach ([Bereich::class, Danach::class, Dokumentrolle::class, Stichtag::class, Vertragsart::class] as $auswahl) {
            array_push($texte, ...array_map(fn ($fall) => $fall->titel(), $auswahl::cases()));
        }
        // Diese Meldungen schreibt das Skript für die Sicherungen selbst in die Datenbank
        preg_match_all("/(?:melden \\w+ |fehler=|THEN )'([^']+)'/", File::get(base_path('docker/sichern.sh')), $skript);
        $this->assertCount(6, $skript[1]);
        $texte = array_values(array_unique([...$texte, ...$skript[1]]));
        $this->assertGreaterThan(700, count($texte));

        foreach (array_diff(array_keys(Sprache::ALLE), ['de']) as $sprache) {
            $uebersetzt = File::json(lang_path("{$sprache}.json"));
            $this->assertSame([], array_values(array_diff($texte, array_keys($uebersetzt))), "Fehlt in lang/{$sprache}.json");
            $this->assertSame([], array_values(array_diff(array_keys($uebersetzt), $texte)), "Nicht mehr nötig in lang/{$sprache}.json");
            foreach ($uebersetzt as $text => $fassung) {
                $this->assertEqualsCanonicalizing(self::platzhalter($text), self::platzhalter($fassung), $text);
            }
            $regeln = fn (string $s) => array_keys(Arr::dot(require lang_path("{$s}/validation.php")));
            $this->assertSame($regeln('de'), $regeln($sprache));
        }
    }

    public function test_jede_person_waehlt_ihre_sprache(): void
    {
        $this->actingAs($this->noa)->get('/einstellungen')->assertInertia(fn (AssertableInertia $s) => $s->where('sprache', 'de')
            ->where('sprachen', ['de' => 'Deutsch', 'en' => 'English']));
        $this->put('/einstellungen/sprache', ['sprache' => 'xx'])->assertSessionHasErrors(['sprache' => 'Diese Auswahl gibt es nicht.']);
        $this->put('/einstellungen/sprache', ['sprache' => 'en'], ['X-Inertia' => 'true'])->assertStatus(409)->assertHeader('X-Inertia-Location', route('einstellungen'));
        $this->assertSame('en', $this->noa->refresh()->sprache);
        $this->get('/einstellungen')->assertSee('<html lang="en"', false)->assertInertia(fn (AssertableInertia $s) => $s->where('sprache', 'en'));
        $this->put('/einstellungen/sprache', ['sprache' => ''])->assertSessionHasErrors(['sprache' => 'Please enter sprache.']);
    }

    public function test_ohne_anmeldung_zaehlt_die_sprache_des_browsers(): void
    {
        foreach (['en-GB,en;q=0.9' => 'en', 'fr-FR' => 'de', 'fr;q=0.9,en;q=0.5' => 'en', 'de-AT' => 'de'] as $browser => $sprache) {
            $this->get('/anmelden', ['Accept-Language' => $browser])->assertSee("<html lang=\"{$sprache}\"", false);
        }
        $this->post('/anmelden', ['email' => 'kim@example.test', 'password' => 'falsch'], ['Accept-Language' => 'en'])
            ->assertSessionHasErrors(['email' => 'Email address or password is incorrect.']);
        $this->get('/gibt-es-nicht', ['Accept-Language' => 'en'])->assertNotFound()->assertInertia(fn (AssertableInertia $s) => $s->where('sprache', 'en'));
    }

    public function test_verlauf_und_betraege_erscheinen_in_der_eigenen_sprache(): void
    {
        $ort = $this->actingAs($this->kim)->post('/vertraege', ['betrag' => '1,234.50'] + self::VERTRAG)->assertSessionHasNoErrors()->headers->get('Location');
        $this->put($ort, ['betrag' => '1.300,00'] + self::VERTRAG)->assertSessionHasErrors(['betrag' => 'Please enter an amount such as 12.99.']);
        $this->put($ort, ['betrag' => '1,300', 'anbieter' => 'Muster AG', 'stand' => null] + self::VERTRAG)->assertSessionHasNoErrors();

        $this->get($ort)->assertInertia(fn (AssertableInertia $s) => $s->where('vertrag.preis', '€1,300.00 per year')
            ->where('vertrag.verlauf.0.text', 'Changed: Provider, Price from €1,234.50 per year to €1,300.00 per year')->where('vertrag.verlauf.0.wann', '1 Oct 2026, Kim'));
        $this->get("{$ort}/bearbeiten")->assertInertia(fn (AssertableInertia $s) => $s->where('vertrag.betrag', '1300.00'));
        $tabelle = $this->get('/vertraege/tabelle')->assertOk()->assertHeader('Content-Disposition', 'attachment; filename="contracts-2026-10-01.csv"')->getContent();
        $this->assertStringContainsString('Name,Type,Item,Provider', $tabelle);
        $this->assertStringContainsString(',1300.00,12,', $tabelle);

        $this->actingAs($this->noa)->get($ort)->assertInertia(fn (AssertableInertia $s) => $s->where('vertrag.preis', "1.300,00\u{a0}€ im Jahr")
            ->where('vertrag.verlauf.0.text', "Geändert: Anbieter, Preis von 1.234,50\u{a0}€ im Jahr auf 1.300,00\u{a0}€ im Jahr"));
        $this->get("{$ort}/bearbeiten")->assertInertia(fn (AssertableInertia $s) => $s->where('vertrag.betrag', '1300,00'));
    }

    public function test_e_mails_kommen_in_der_sprache_der_empfaenger(): void
    {
        $this->actingAs($this->noa)->post('/vertraege', self::VERTRAG)->assertSessionHasNoErrors();
        Notification::fake();
        $this->travelTo('2026-12-01 08:00');
        $this->artisan('app:erinnern')->assertSuccessful();
        foreach ([[$this->kim, 'Haftpflicht: Cancel by 31 Dec 2026', 'Hello Kim!', 'Open contract'], [$this->noa, 'Haftpflicht: Kündigen bis 31.12.2026', 'Hallo Noa!', 'Vertrag öffnen']] as [$wer, $betreff, $gruss, $knopf]) {
            Notification::assertSentTo($wer, Vertragserinnerung::class, function (Vertragserinnerung $n) use ($wer, $betreff, $gruss, $knopf) {
                $mail = Sprache::als($wer->preferredLocale(), fn () => $n->toMail($wer));
                $this->assertSame([$betreff, $gruss, $knopf], [$mail->subject, $mail->greeting, $mail->actionText]);

                return true;
            });
        }
        $this->assertSame('de', app()->getLocale());

        config(['mail.default' => 'smtp']);
        $this->actingAs($this->kim)->put('/einstellungen/email', ['email' => 'neu@example.test', 'aktuell' => 'password'])->assertSessionHasNoErrors();
        Notification::assertSentOnDemand(EmailBestaetigen::class, fn (EmailBestaetigen $n) => $n->locale === 'en');
    }

    public function test_das_protokoll_ist_uebersetzt_und_bleibt_deutsch_gespeichert(): void
    {
        Protokoll::schreiben(Bereich::Personen, ':name hat die Rolle von :wem geändert: :rolle.', $this->haushalt->id,
            details: Satz::satz('Von :adresse', ['adresse' => '192.0.2.1']), werte: ['name' => 'Kim', 'wem' => ':name', 'rolle' => Satz::satz('Mitglied')]);
        $eintrag = DB::table('protokoll')->orderByDesc('id')->first();
        $this->assertSame(['Kim hat die Rolle von :name geändert: Mitglied.', 'Von 192.0.2.1'], [$eintrag->text, $eintrag->details]);
        // Ältere Einträge und solche aus dem Skript für die Sicherungen haben keine Vorlage
        DB::table('protokoll')->insert(array_map(fn (string $text) => ['zeitpunkt' => now(), 'stufe' => 'info', 'bereich' => 'sicherung', 'text' => $text, 'mandant_id' => $this->haushalt->id],
            ['Kim hat sich angemeldet.', 'Die angeforderte Sicherung ist fertig.']));

        $this->actingAs($this->kim)->get('/einstellungen/erweitert')->assertInertia(fn (AssertableInertia $s) => $s
            ->where('protokoll.eintraege.0.text', 'The requested backup is ready.')->where('protokoll.eintraege.0.zeit', '1 Oct 2026, 10:00')
            ->where('protokoll.eintraege.1.text', 'Kim hat sich angemeldet.')
            ->where('protokoll.eintraege.2.text', "Kim changed :name's role: Member.")->where('protokoll.eintraege.2.details', 'From 192.0.2.1'));
    }
}
