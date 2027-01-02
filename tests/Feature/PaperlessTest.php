<?php

namespace Tests\Feature;

use App\Enums\Rolle;
use App\Jobs\DokumentAbholen;
use App\Models\Dokument;
use App\Models\Mandant;
use App\Models\Mitgliedschaft;
use App\Models\User;
use App\Models\Vertrag;
use App\Support\Zugriff;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class PaperlessTest extends TestCase
{
    private const AUFGABE = 'c51bd61c-70cf-4142-8c18-646ebba5d27a';

    private Mandant $haushalt;

    private User $kim;

    private User $noa;

    private User $fremd;

    /** @var array<int, array{title: string, sichtbar: list<string>}> Dokumente im nachgestellten Paperless-ngx */
    private array $dokumente = [
        1 => ['title' => 'Police Haftpflicht', 'sichtbar' => ['kim-key'], 'document_type' => 1, 'correspondent' => 4, 'tags' => [7]],
        2 => ['title' => 'Noas Geheimnis', 'sichtbar' => ['noa-key'], 'document_type' => 1, 'correspondent' => null, 'tags' => []],
        3 => ['title' => 'Stromrechnung', 'sichtbar' => ['kim-key', 'noa-key'], 'document_type' => 2, 'correspondent' => null, 'tags' => []],
    ];

    private string $inhalt = 'application/pdf';

    /** @var array<string, mixed> Antwort auf die Frage nach einer Aufgabe */
    private array $aufgabe = ['status' => 'started'];

    private array $hochgeladen = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->haushalt = Mandant::create(['name' => 'Muster']);
        $this->haushalt->update(['paperless_url' => 'http://paperless.test', 'paperless_typen' => [1], 'paperless_arten' => [7 => 'versicherung']]);
        $this->kim = $this->person($this->haushalt, Rolle::Verwalter, ['name' => 'Kim']);
        $this->noa = $this->person($this->haushalt, angaben: ['name' => 'Noa']);
        $this->fremd = $this->person(Mandant::create(['name' => 'Fremd']), Rolle::Verwalter);
        $this->mitglied($this->kim)->update(['paperless_token' => 'kim-key']);
        $this->mitglied($this->noa)->update(['paperless_token' => 'noa-key']);
        config(['database.anwendung' => ['rolle' => 'vv_test_app', 'passwort' => 'x']]);
        $this->artisan('app:datenbankrolle')->assertSuccessful();
        DB::statement('SET ROLE vv_test_app');
        Http::preventStrayRequests();
        Http::fake(['paperless.test/*' => $this->paperless(...)]);
    }

    private function mitglied(User $user): Mitgliedschaft
    {
        return Mitgliedschaft::where('user_id', $user->id)->sole();
    }

    private function paperless(Request $r)
    {
        $key = substr($r->header('Authorization')[0], 6);
        if (! in_array($key, ['kim-key', 'noa-key'], true)) {
            return Http::response(['detail' => 'Invalid token.'], 401);
        }
        $pfad = parse_url($r->url(), PHP_URL_PATH);
        parse_str((string) parse_url($r->url(), PHP_URL_QUERY), $filter);
        $sichtbar = array_filter($this->dokumente, fn ($d) => in_array($key, $d['sichtbar'], true));
        $form = fn ($id) => ['id' => $id, 'created' => '2025-03-01'] + array_diff_key($sichtbar[$id], ['sichtbar' => 1]);
        if (preg_match('#^/api/documents/(\d+)/(preview/)?$#', $pfad, $t)) {
            return match (true) {
                ! isset($sichtbar[$t[1]]) => Http::response('', isset($t[2]) ? 403 : 404, ['X-Api-Version' => '10']),
                isset($t[2]) => Http::response("Datei {$t[1]}", 200, ['Content-Type' => $this->inhalt]),
                default => Http::response($form((int) $t[1])),
            };
        }
        if ($pfad === '/api/documents/post_document/') {
            $this->assertSame('POST', $r->method());
            $this->hochgeladen = array_column($r->data(), 'contents', 'name') + ['datei' => collect($r->data())->firstWhere('name', 'document')['filename']];

            return $key === 'noa-key' ? Http::response('', 403, ['X-Api-Version' => '10']) : Http::response(json_encode(self::AUFGABE));
        }
        $this->assertSame('GET', $r->method(), 'Vorhandenes wird nie geändert');
        $ergebnis = match ($pfad) {
            '/api/tasks/' => $filter['task_id'] === self::AUFGABE ? [$this->aufgabe] : [],
            '/api/documents/' => array_map($form, array_keys(array_filter($sichtbar, fn ($d) => (! isset($filter['document_type__id__in']) || in_array($d['document_type'], explode(',', $filter['document_type__id__in'])))
                && (! isset($filter['text']) || str_contains($d['title'], $filter['text']))))),
            '/api/document_types/' => [['id' => 1, 'name' => 'Vertrag'], ['id' => 2, 'name' => 'Rechnung']],
            '/api/correspondents/' => [['id' => 4, 'name' => 'Musterversicherung']],
            '/api/tags/' => [['id' => 7, 'name' => 'Haftpflicht']],
        };

        return Http::response(['count' => count($ergebnis), 'results' => $ergebnis]);
    }

    private function vertrag(User $user, bool $privat = false, array $mehr = []): string
    {
        return parse_url($this->actingAs($user)->post('/vertraege', $mehr + ['name' => 'Haftpflicht', 'art' => 'versicherung', 'privat' => $privat, 'frist_einheit' => 'monate', 'stichtag' => 'tag', 'zahlung_monate' => 1])
            ->assertSessionHasNoErrors()->headers->get('Location'), PHP_URL_PATH);
    }

    private function verknuepft(User $user, string $pfad): string
    {
        $id = null;
        $this->actingAs($user)->get($pfad)->assertInertia(function (AssertableInertia $s) use (&$id) {
            $id = $s->toArray()['props']['vertrag']['dokumente'][0]['id'];
        });

        return "{$pfad}/dokumente/{$id}";
    }

    private function titel(User $user, string $adresse = '/vertraege/dokumente'): array
    {
        $titel = [];
        $this->actingAs($user)->get($adresse)->assertOk()->assertInertia(function (AssertableInertia $s) use (&$titel) {
            $titel = array_column($s->toArray()['props']['dokumente'], 'titel');
        });

        return $titel;
    }

    public function test_jede_person_sieht_nur_ihre_dokumente(): void
    {
        $this->assertSame(['Police Haftpflicht'], $this->titel($this->kim));
        $this->assertSame(['Noas Geheimnis'], $this->titel($this->noa));
        $this->assertSame(['Stromrechnung'], $this->titel($this->noa, '/vertraege/dokumente?suche=Strom'));
        $this->assertSame([], $this->titel($this->kim, '/vertraege/dokumente?suche=Geheimnis'));
        $this->assertSame([], $this->titel($this->fremd));
        $this->actingAs($this->kim)->get('/paperless/2/ansehen')->assertRedirect('/paperless/fehler');
        $this->get('/paperless/fehler')->assertOk();
    }

    public function test_verknuepfen_nur_mit_eigenem_zugriff(): void
    {
        $pfad = $this->vertrag($this->kim);
        $this->post("{$pfad}/dokumente", ['dokument' => 2])->assertSessionHasErrors('allgemein');
        $this->assertSame(0, Dokument::count());
        $this->post("{$pfad}/dokumente", ['dokument' => 1])->assertRedirect($pfad);
        $this->post("{$pfad}/dokumente", ['dokument' => 1]);
        $d = Dokument::sole();
        $this->assertSame(['Police Haftpflicht', '2025-03-01', 'vertrag', $this->kim->id], [$d->titel, $d->datum->toDateString(), $d->rolle->value, $d->user_id]);
        $this->assertSame([], $this->titel($this->kim), 'Verknüpfte Dokumente sind zugeordnet');
        $this->assertSame([], $this->titel($this->kim, "{$pfad}/dokumente?suche=Police"));
    }

    public function test_gemeinsamer_vertrag_gibt_das_dokument_im_haushalt_frei(): void
    {
        $pfad = $this->vertrag($this->kim);
        $this->post("{$pfad}/dokumente", ['dokument' => 1]);
        $dokument = $this->verknuepft($this->noa, $pfad);
        $antwort = $this->get("{$dokument}/ansehen")->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertSame('Datei 1', $antwort->streamedContent());
        $this->assertStringStartsWith('inline; filename="Police Haftpflicht.pdf"', $antwort->headers->get('Content-Disposition'));
        // Ohne Verknüpfung bleibt es verschlossen
        $this->get('/paperless/1/ansehen')->assertRedirect('/paperless/fehler');
        // Wer den Haushalt verlässt, gibt nichts mehr frei
        $this->mitglied($this->kim)->delete();
        $this->actingAs($this->noa)->get("{$dokument}/ansehen")->assertRedirect('/paperless/fehler');
    }

    public function test_private_und_fremde_vertraege_bleiben_verschlossen(): void
    {
        $privat = $this->vertrag($this->noa, true);
        $this->post("{$privat}/dokumente", ['dokument' => 2])->assertSessionHasNoErrors();
        $dokument = $this->verknuepft($this->noa, $privat);
        foreach ([$this->kim, $this->fremd] as $andere) {
            $this->actingAs($andere)->get("{$privat}/dokumente")->assertNotFound();
            $this->get("{$dokument}/ansehen")->assertNotFound();
            $this->put($dokument, ['rolle' => 'rechnung'])->assertNotFound();
            $this->delete($dokument)->assertNotFound();
            $this->post("{$privat}/dokumente", ['dokument' => 3])->assertNotFound();
            Zugriff::als($this->mitglied($andere));
            $this->assertSame(0, Dokument::count(), 'Auch die Datenbank gibt nichts heraus');
        }
        // Über einen eigenen Vertrag kommt man nicht an das Dokument eines anderen
        $eigener = $this->vertrag($this->kim);
        $this->get("{$eigener}/dokumente/".basename($dokument).'/ansehen')->assertNotFound();
    }

    public function test_neuer_vertrag_aus_einem_dokument(): void
    {
        $this->actingAs($this->kim)->get('/vertraege/neu')->assertOk();
        $this->get('/vertraege/neu?dokument=1')->assertInertia(fn (AssertableInertia $s) => $s
            ->where('dokument', ['id' => 1, 'titel' => 'Police Haftpflicht', 'anbieter' => 'Musterversicherung', 'art' => 'versicherung']));
        $this->get('/vertraege/neu?dokument=2')->assertRedirect('/vertraege/dokumente')->assertSessionHasErrors('allgemein');
        $this->vertrag($this->kim, mehr: ['dokument' => 1]);
        $this->assertSame(1, Dokument::sole()->paperless_id);
        // Der Vertrag bleibt, auch wenn das Verknüpfen scheitert
        $this->post('/vertraege', ['name' => 'Zweiter', 'art' => 'abo', 'privat' => false, 'frist_einheit' => 'monate', 'stichtag' => 'tag', 'zahlung_monate' => 1, 'dokument' => 2])->assertSessionHasErrors('allgemein');
        $this->assertSame([2, 1], [Vertrag::count(), Dokument::count()]);
    }

    public function test_kein_vertrag_blendet_aus(): void
    {
        $this->actingAs($this->kim)->put('/paperless/2/ausblenden')->assertSessionHasErrors('allgemein');
        $this->put('/paperless/1/ausblenden')->assertSessionHasNoErrors();
        $this->assertSame([], $this->titel($this->kim));
        $this->assertSame(['Police Haftpflicht'], $this->titel($this->kim, '/vertraege/dokumente?ausgeblendete=1'));
        $this->actingAs($this->fremd)->delete('/paperless/1/ausblenden');
        $this->assertSame([], $this->titel($this->kim));
        $this->delete('/paperless/1/ausblenden');
        $this->assertSame(['Police Haftpflicht'], $this->titel($this->kim));
    }

    public function test_schluessel_ist_verschluesselt_und_verlaesst_den_server_nicht(): void
    {
        $this->actingAs($this->kim)->put('/einstellungen/paperless/zugang', ['schluessel' => 'falsch'])->assertSessionHasErrors('schluessel');
        $this->put('/einstellungen/paperless/zugang', ['schluessel' => ' noa-key '])->assertSessionHasNoErrors();
        $this->assertStringNotContainsString('noa-key', DB::table('mitgliedschaften')->where('user_id', $this->kim->id)->value('paperless_token'));
        foreach (['/einstellungen/paperless', '/einstellungen/paperless/anbindung', '/einstellungen/haushalt', '/vertraege/dokumente'] as $seite) {
            $this->assertStringNotContainsString('noa-key', $this->get($seite)->assertOk()->getContent());
        }
        $this->delete('/einstellungen/paperless/zugang');
        $this->assertNull($this->mitglied($this->kim)->paperless_token);
        $this->assertNotNull($this->mitglied($this->noa)->paperless_token);
    }

    public function test_adresse_nur_durch_verwalter_und_ohne_alte_schluessel(): void
    {
        $adresse = '/einstellungen/paperless/adresse';
        $this->actingAs($this->noa)->put($adresse, ['adresse' => 'http://boese.test'])->assertForbidden();
        $this->put('/einstellungen/paperless/erkennung', ['typen' => [], 'tags' => [], 'arten' => []])->assertForbidden();
        $this->get('/einstellungen/paperless')->assertOk()->assertInertia(fn (AssertableInertia $s) => $s->where('verbunden', true)->missing('adresse')->missing('typen'));
        $this->actingAs($this->fremd)->get('/einstellungen/paperless/anbindung')->assertInertia(fn (AssertableInertia $s) => $s->where('typen', []));
        $this->actingAs($this->kim);
        foreach (['ftp://paperless.test', 'file:///etc/passwd', 'http://kim:x@paperless.test', 'http://localhost:8000', 'http://paperless.test/?a=1', 'quatsch'] as $falsch) {
            $this->put($adresse, ['adresse' => $falsch])->assertSessionHasErrors('adresse');
        }
        $this->put($adresse, ['adresse' => 'http://paperless.test/dashboard'])->assertSessionHasNoErrors();
        $this->assertNotNull($this->mitglied($this->noa)->paperless_token, 'Gleiche Adresse, gleiche Schlüssel');

        $gemeinsam = $this->vertrag($this->kim);
        $this->post("{$gemeinsam}/dokumente", ['dokument' => 1]);
        $privat = $this->vertrag($this->noa, true);
        $this->post("{$privat}/dokumente", ['dokument' => 2]);

        $this->actingAs($this->kim)->put($adresse, ['adresse' => 'https://paperless.example.test/', 'gleiches' => true])->assertSessionHasNoErrors();
        $this->haushalt->refresh();
        $this->assertSame(['https://paperless.example.test', [1]], [$this->haushalt->paperless_url, $this->haushalt->paperless_typen]);
        $this->assertSame(0, Mitgliedschaft::whereNotNull('paperless_token')->count());
        $this->verknuepft($this->noa, $privat);

        // Ein anderes Paperless-ngx: Die alten Nummern dürfen dort nichts freigeben
        $this->actingAs($this->kim)->put($adresse, ['adresse' => 'https://neu.example.test'])->assertRedirect()->assertSessionHasNoErrors();
        DB::statement('RESET ROLE');
        $this->assertSame([0, 2], [Dokument::count(), Vertrag::count()]);
        $this->assertSame([], $this->haushalt->refresh()->paperless_typen);
    }

    public function test_ausfall_und_neue_fassung(): void
    {
        $pfad = $this->vertrag($this->kim);
        $stoerung = fn ($antwort) => Http::swap(tap(new Factory)->fake($antwort));
        foreach ([fn () => throw new ConnectionException('aus'), fn () => Http::response('<html>', 200), fn () => Http::response('', 500), fn () => Http::response('', 302, ['Location' => 'http://boese.test'])] as $antwort) {
            $stoerung($antwort);
            $this->get('/vertraege/dokumente')->assertOk()->assertInertia(fn (AssertableInertia $s) => $s->whereType('fehler', 'string')->where('dokumente', []));
            $this->get('/einstellungen/paperless')->assertOk()->assertInertia(fn (AssertableInertia $s) => $s->whereType('fehler', 'string'));
            $this->get('/einstellungen/paperless/anbindung')->assertOk();
            $this->get($pfad)->assertOk();
            $this->get('/')->assertOk();
        }
        // Versteht ein künftiges Paperless-ngx unsere Fassung nicht mehr, nehmen wir seine eigene
        $stoerung(fn (Request $r) => str_contains($r->header('Accept')[0], 'version') ? Http::response('', 406) : $this->paperless($r));
        $this->assertSame(['Police Haftpflicht'], $this->titel($this->kim));
    }

    public function test_nur_ungefaehrliche_dateien_oeffnen_im_browser(): void
    {
        foreach (['text/html', 'image/svg+xml', 'application/xhtml+xml', ''] as $this->inhalt) {
            $this->actingAs($this->kim)->get('/paperless/1/ansehen')->assertOk()->assertHeader('Content-Type', 'application/octet-stream')
                ->assertHeader('Content-Disposition', 'attachment; filename="Dokument 1"');
        }
    }

    public function test_erkennung_und_art(): void
    {
        $this->actingAs($this->kim)->put('/einstellungen/paperless/erkennung', ['typen' => ['2', 2], 'tags' => [], 'arten' => [7 => 'abo', 8 => null]])->assertSessionHasNoErrors();
        $this->haushalt->refresh();
        $this->assertSame([[2], [7 => 'abo']], [$this->haushalt->paperless_typen, $this->haushalt->paperless_arten]);
        $this->put('/einstellungen/paperless/erkennung', ['typen' => ['1) or 1'], 'tags' => [], 'arten' => [7 => 'quatsch']])->assertSessionHasErrors(['typen.0', 'arten.7']);
        $this->assertSame(['Stromrechnung'], $this->titel($this->kim));

        $pfad = $this->vertrag($this->kim);
        $this->post("{$pfad}/dokumente", ['dokument' => 3]);
        $dokument = $this->verknuepft($this->kim, $pfad);
        $this->assertSame('rechnung', Dokument::sole()->rolle->value);
        $this->put($dokument, ['rolle' => 'nachtrag'])->assertSessionHasNoErrors();
        $this->put($dokument, ['rolle' => 'quatsch'])->assertSessionHasErrors('rolle');
        $this->delete($dokument)->assertSessionHasNoErrors();
        $this->get($pfad)->assertInertia(fn (AssertableInertia $s) => $s->where('vertrag.dokumente', [])->where('vertrag.verlauf.0.text', 'Dokument gelöst: Stromrechnung'));
    }

    private function datei(string $inhalt = "%PDF-1.4\n%%EOF", string $name = 'police.pdf'): UploadedFile
    {
        // Keine nachgestellte Datei, denn die verrät ihre Art über den Namen statt über den Inhalt
        file_put_contents($ort = tempnam(sys_get_temp_dir(), 'vv'), $inhalt);

        return new UploadedFile($ort, $name, test: true);
    }

    private function abholen(): void
    {
        (new DokumentAbholen(Dokument::query()->max('id'), $this->mitglied($this->kim)->id, self::AUFGABE))->withFakeQueueInteractions()->handle();
        Zugriff::als($this->mitglied($this->kim));
    }

    public function test_hochladen_legt_in_paperless_ab_und_verknuepft(): void
    {
        Queue::fake();
        $pfad = $this->vertrag($this->kim, mehr: ['anbieter' => 'MUSTERversicherung']);
        $this->post("{$pfad}/hochladen", ['datei' => $this->datei(name: '../../böse".html'), 'titel' => 'Neue Police', 'typ' => 1])->assertRedirect($pfad)->assertSessionHasNoErrors();
        $this->assertSame(['neue-police.pdf', 'Neue Police', '1', '4'], [$this->hochgeladen['datei'], $this->hochgeladen['title'], (string) $this->hochgeladen['document_type'], (string) $this->hochgeladen['correspondent']]);
        Queue::assertPushed(DokumentAbholen::class, 1);
        $stand = fn (string $s) => $this->get($pfad)->assertInertia(fn (AssertableInertia $i) => $i->where('vertrag.dokumente.0.stand', $s));
        $stand('wartet');
        $this->get("{$pfad}/dokumente/".Dokument::sole()->id.'/ansehen')->assertNotFound();

        $this->abholen();
        $this->assertNull(Dokument::sole()->paperless_id, 'Paperless arbeitet noch');
        $this->aufgabe = ['status' => 'success', 'result_data' => ['document_id' => 1]];
        $this->abholen();
        $d = Dokument::sole();
        $this->assertSame([1, 'Police Haftpflicht', 'vertrag'], [$d->paperless_id, $d->titel, $d->rolle->value]);
        $stand('bereit');

        // Dieselbe Datei noch einmal: kein zweiter Eintrag
        $this->post("{$pfad}/hochladen", ['datei' => $this->datei(), 'titel' => 'Doppelt']);
        $this->aufgabe = ['status' => 'success', 'result_data' => ['duplicate_of' => 1]];
        $this->abholen();
        $this->assertSame(1, Dokument::sole()->paperless_id);
    }

    public function test_hochladen_scheitert_verstaendlich(): void
    {
        Queue::fake();
        $pfad = $this->vertrag($this->kim);
        foreach ([$this->datei('<?php echo 1;', 'police.pdf'), $this->datei('<svg xmlns="http://www.w3.org/2000/svg"/>', 'bild.png'), UploadedFile::fake()->create('gross.pdf', 33 * 1024, 'application/pdf'), 'quatsch', null] as $falsch) {
            $this->post("{$pfad}/hochladen", ['datei' => $falsch, 'titel' => 'X'])->assertSessionHasErrors('datei');
        }
        $this->actingAs($this->noa)->post("{$pfad}/hochladen", ['datei' => $this->datei(), 'titel' => 'X'])
            ->assertSessionHasErrors(['datei' => 'Dein Paperless-Konto darf keine Dokumente hinzufügen.']);
        $this->assertSame(0, Dokument::count());
        Queue::assertNothingPushed();

        $this->actingAs($this->kim);
        foreach ([['status' => 'failure', 'result_data' => ['error_message' => 'x']], ['status' => 'success', 'result_data' => ['duplicate_of' => 2]]] as $this->aufgabe) {
            $this->post("{$pfad}/hochladen", ['datei' => $this->datei(), 'titel' => 'X']);
            $this->abholen();
            $d = Dokument::sole();
            $this->assertSame([null, 'fehler'], [$d->paperless_id, $d->stand()]);
            $this->delete("{$pfad}/dokumente/{$d->id}")->assertSessionHas('meldung', 'Der Eintrag ist entfernt.');
        }
    }

    public function test_hochladen_nur_zu_eigenen_vertraegen(): void
    {
        Queue::fake();
        $privat = $this->vertrag($this->noa, true);
        foreach ([$this->kim, $this->fremd] as $andere) {
            $this->actingAs($andere)->get("{$privat}/hochladen")->assertNotFound();
            $this->post("{$privat}/hochladen", ['datei' => $this->datei(), 'titel' => 'X'])->assertNotFound();
        }
        $this->assertSame([], $this->hochgeladen);
        $pfad = $this->vertrag($this->fremd);
        $this->get("{$pfad}/hochladen")->assertOk();
        $this->post("{$pfad}/hochladen", ['datei' => $this->datei(), 'titel' => 'X'])->assertSessionHasErrors('datei');
    }

    public function test_verbinden_nennt_die_wahre_ursache(): void
    {
        $this->actingAs($this->kim);
        $meldung = function ($antwort) {
            Http::swap((new Factory)->fake(fn () => $antwort));

            return $this->put('/einstellungen/paperless/zugang', ['schluessel' => 'kim-key'])->assertSessionHasErrors('schluessel')->getSession()->get('errors')->first('schluessel');
        };
        $this->assertStringContainsString('darf keine Dokumente ansehen', $meldung(Http::response(['detail' => 'x'], 403, ['X-Api-Version' => '10'])));
        foreach ([403, 404] as $code) {
            $this->assertStringContainsString("vorher abgewiesen (Fehler {$code})", $meldung(Http::response('<html>Forbidden</html>', $code)));
        }
    }

    public function test_dokumente_ohne_recht_auf_dokumenttypen(): void
    {
        Http::swap((new Factory)->fake(fn (Request $r) => str_contains($r->url(), '/documents/') ? $this->paperless($r) : Http::response(['detail' => 'x'], 403)));
        $this->assertSame(['Police Haftpflicht'], $this->titel($this->kim));
    }
}
