<?php

namespace App\Support;

use App\Enums\Dokumentrolle;
use App\Exceptions\PaperlessFehler;
use App\Models\Mitgliedschaft;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * Spricht über die offizielle Schnittstelle mit Paperless-ngx, immer mit dem Zugang einer bestimmten Person.
 * Außer hochladen() stellt diese Klasse nur GET-Anfragen: Vorhandene Dokumente werden nie geändert oder gelöscht.
 */
class Paperless
{
    /** Getestete Fassung der Schnittstelle. Bietet ein neueres Paperless sie nicht mehr an, gilt dessen eigene Vorgabe. */
    private const FASSUNG = 10;

    private const FELDER = 'id,title,created,correspondent,document_type,tags';

    private const HOECHSTENS = 1000;

    private bool $ohneFassung = false;

    public function __construct(private readonly string $url, #[\SensitiveParameter] private readonly string $token) {}

    public static function fuer(Mitgliedschaft $m): ?self
    {
        return $m->mandant->paperless_url && $m->paperless_token ? new self($m->mandant->paperless_url, $m->paperless_token) : null;
    }

    /** Schlägt mit einer verständlichen Meldung fehl, wenn Adresse oder Schlüssel nicht stimmen */
    public function pruefen(): void
    {
        try {
            $this->liste('documents', ['fields' => 'id', 'page_size' => 1]);
        } catch (PaperlessFehler $e) {
            throw $e->gibtEsNicht ? new PaperlessFehler(__('Der Schlüssel stimmt, aber dein Paperless-Konto darf keine Dokumente ansehen. Ein Administrator kann dir das Recht dort unter „Benutzer & Gruppen“ geben.')) : $e;
        }
    }

    /** @return list<array{id: int, titel: string, datum: ?string, korrespondent: ?int, typ: ?int, tags: list<int>}> */
    public function dokumente(array $filter): array
    {
        return array_map($this->dokumentAusAntwort(...), $this->liste('documents', $filter + ['fields' => self::FELDER, 'ordering' => '-created', 'page_size' => self::HOECHSTENS]));
    }

    public function suchen(string $text): array
    {
        return array_map($this->dokumentAusAntwort(...), $this->liste('documents', ['text' => $text, 'fields' => self::FELDER, 'page_size' => 50]));
    }

    public function dokument(int $id): array
    {
        return $this->dokumentAusAntwort($this->json("documents/{$id}/", ['fields' => self::FELDER]));
    }

    /** @return array<int, string> Nummer und Name von tags, document_types oder correspondents */
    public function namen(string $art): array
    {
        $namen = [];
        try {
            $liste = $this->liste($art, ['page_size' => self::HOECHSTENS]);
        } catch (PaperlessFehler $e) {
            // Ohne Recht auf die Namen bleiben die Dokumente trotzdem nutzbar
            $liste = $e->gibtEsNicht ? [] : throw $e;
        }
        foreach ($liste as $eintrag) {
            if (is_int($eintrag['id'] ?? null) && is_string($eintrag['name'] ?? null)) {
                $namen[$eintrag['id']] = $eintrag['name'];
            }
        }
        natcasesort($namen);

        return $namen;
    }

    /** Vorschau als Datenstrom, damit auch große Dateien nicht in den Arbeitsspeicher müssen */
    public function vorschau(int $id): Response
    {
        return $this->anfrage("documents/{$id}/preview/", [], fn (PendingRequest $r) => $r->withOptions(['stream' => true])->timeout(25));
    }

    /** Vorschlag aus dem Dokumenttyp, den das Dokument in Paperless-ngx hat */
    public function rolle(array $dokument): Dokumentrolle
    {
        return Dokumentrolle::ausTyp($dokument['typ'] ? ($this->namen('document_types')[$dokument['typ']] ?? null) : null);
    }

    /** Legt ein neues Dokument an, es gehört in Paperless-ngx dieser Person. Gibt die Nummer der Aufgabe zurück. */
    public function hochladen(string $datei, string $titel, string $endung, ?int $typ, ?string $anbieter): string
    {
        $felder = ['title' => $titel];
        if ($typ) {
            $felder['document_type'] = $typ;
        }
        // Gibt es den Anbieter dort schon als Korrespondenten, gleich zuordnen. Sonst entscheidet Paperless-ngx.
        $gleich = $anbieter ? array_filter($this->namen('correspondents'), fn ($name) => Str::lower($name) === Str::lower($anbieter)) : [];
        if ($gleich) {
            $felder['correspondent'] = array_key_first($gleich);
        }
        $name = (Str::slug($titel, '-', 'de') ?: 'dokument').".{$endung}";
        // Neu öffnen, falls die Anfrage ohne Fassung wiederholt wird
        $aufgabe = $this->anfrage('documents/post_document/', $felder, fn (PendingRequest $r) => $r->timeout(25)->attach('document', fopen($datei, 'rb'), $name), 'post')->json();

        return is_string($aufgabe) && Str::isUuid($aufgabe) ? $aufgabe : throw new PaperlessFehler(__('Paperless-ngx hat unerwartet geantwortet. Sieh dort nach, ob das Dokument angekommen ist.'));
    }

    /** Nummer des fertigen Dokuments, 0 wenn es gescheitert ist, null solange es dauert */
    public function aufgabe(string $aufgabe): ?int
    {
        $stand = $this->liste('tasks', ['task_id' => $aufgabe])[0] ?? [];
        $ergebnis = (array) ($stand['result_data'] ?? []);
        $nummer = $ergebnis['document_id'] ?? $ergebnis['duplicate_of'] ?? null;

        return match (true) {
            is_int($nummer) => $nummer,
            in_array(strtolower((string) ($stand['status'] ?? '')), ['failure', 'revoked', 'success'], true) => 0,
            default => null,
        };
    }

    private function dokumentAusAntwort(array $d): array
    {
        if (! is_int($d['id'] ?? null)) {
            throw new PaperlessFehler(__('Paperless-ngx hat unerwartet geantwortet.'));
        }
        $datum = substr((string) ($d['created'] ?? ''), 0, 10);

        return [
            'id' => $d['id'],
            'titel' => Str::limit((string) ($d['title'] ?? '') ?: __('Ohne Titel'), 250),
            'datum' => preg_match('/^\d{4}-\d\d-\d\d$/', $datum) ? $datum : null,
            'korrespondent' => $d['correspondent'] ?? null,
            'typ' => $d['document_type'] ?? null,
            'tags' => array_values(array_filter((array) ($d['tags'] ?? []), is_int(...))),
        ];
    }

    private function liste(string $pfad, array $filter): array
    {
        $liste = $this->json("{$pfad}/", $filter)['results'] ?? null;

        return is_array($liste) ? array_values(array_filter($liste, is_array(...))) : throw new PaperlessFehler(__('Unter dieser Adresse antwortet kein Paperless-ngx.'));
    }

    private function json(string $pfad, array $filter): array
    {
        $daten = $this->anfrage($pfad, $filter)->json();

        return is_array($daten) ? $daten : throw new PaperlessFehler(__('Unter dieser Adresse antwortet kein Paperless-ngx.'));
    }

    private function anfrage(string $pfad, array $filter, ?callable $anpassen = null, string $art = 'get'): Response
    {
        $r = Http::withToken($this->token, 'Token')
            ->accept('application/json'.($this->ohneFassung ? '' : '; version='.self::FASSUNG))
            ->connectTimeout(5)->timeout(15)
            // Damit die Anfragen im Protokoll eines Reverse Proxys zu erkennen sind
            ->withUserAgent('Vertragsverwaltung')
            // Einer Weiterleitung zu folgen hieße, den Schlüssel an eine andere Adresse zu geben
            ->withoutRedirecting();
        try {
            $antwort = ($anpassen ? $anpassen($r) : $r)->{$art}("{$this->url}/api/{$pfad}", $filter);
        } catch (ConnectionException) {
            throw new PaperlessFehler(__('Paperless-ngx ist nicht erreichbar. Verträge und Fristen funktionieren trotzdem.'));
        }
        if ($antwort->status() === 406 && ! $this->ohneFassung) {
            $this->ohneFassung = true;

            return $this->anfrage($pfad, $filter, $anpassen, $art);
        }

        return match (true) {
            $antwort->ok() => $antwort,
            $antwort->status() === 401 => throw new PaperlessFehler(__('Paperless-ngx nimmt deinen Schlüssel nicht an. Trage ihn unter Einstellungen neu ein.')),
            in_array($antwort->status(), [403, 404], true) && ! self::vonPaperless($antwort) => throw new PaperlessFehler(__('Die Anfrage kommt nicht bei Paperless-ngx an, sondern wird vorher abgewiesen (Fehler :status). Meist liegt das an einem Zugriffsschutz im Reverse Proxy. Erlaube dort die IP-Adresse dieses Servers oder trage die direkte Adresse im Heimnetz ein.', ['status' => $antwort->status()])),
            $art === 'post' && $antwort->status() === 403 => throw new PaperlessFehler(__('Dein Paperless-Konto darf keine Dokumente hinzufügen.')),
            $antwort->status() === 400 => throw new PaperlessFehler(__('Paperless-ngx lehnt die Angaben ab.')),
            $antwort->status() === 413 => throw new PaperlessFehler(__('Die Datei ist für deinen Paperless-Server zu groß.')),
            in_array($antwort->status(), [403, 404], true) => throw new PaperlessFehler(__('Das gibt es in Paperless-ngx nicht, oder du darfst es dort nicht sehen.'), gibtEsNicht: true),
            $antwort->redirect() => throw new PaperlessFehler(__('Die Paperless-Adresse leitet weiter. Trage die endgültige Adresse ein, meist mit https.')),
            default => throw new PaperlessFehler(__('Paperless-ngx meldet einen Fehler (:status).', ['status' => $antwort->status()])),
        };
    }

    /** Nach erfolgreicher Anmeldung nennt Paperless-ngx in jeder Antwort seine Fassung */
    private static function vonPaperless(Response $antwort): bool
    {
        return $antwort->header('X-Api-Version') !== '' || $antwort->header('X-Version') !== '' || is_string($antwort->json('detail'));
    }
}
