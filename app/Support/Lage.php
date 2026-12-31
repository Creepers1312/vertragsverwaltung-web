<?php

namespace App\Support;

use App\Enums\Stand;
use App\Models\Vertrag;
use Carbon\CarbonImmutable;

/** Wo ein Vertrag gerade steht: nächster Schritt, Folge und mögliche Entscheidungen. Fristen selbst rechnet Frist. */
final readonly class Lage
{
    /** So lange vor dem Kündigungstag steht die Entscheidung an */
    public const VORLAUF_TAGE = 90;

    private const DRINGEND_TAGE = 30;

    private const SPAETER_TAGE = 7;

    /** @param list<string> $aktionen */
    private function __construct(
        public string $titel,
        public string $folge,
        public string $status,
        public string $farbe = '',
        public ?CarbonImmutable $datum = null,
        public ?int $tage = null,
        public array $aktionen = [],
        public bool $entscheiden = false,
        public bool $pruefen = false,
        public bool $archiv = false,
    ) {}

    public static function fuer(Vertrag $v, ?CarbonImmutable $heute = null): self
    {
        $heute ??= Anzeige::heute();

        return match ($v->stand) {
            Stand::Laufend => self::laufend($v, $heute),
            Stand::Geplant => self::geplant($v, $heute),
            Stand::Verschickt => new self(
                'Bestätigung steht aus',
                'Am '.Anzeige::datum($v->verschickt_am).' verschickt'.($v->kuendigung_zum ? ', gekündigt zum '.Anzeige::datum($v->kuendigung_zum) : '')
                    .'. Ohne Bestätigung ist unklar, ob die Kündigung gilt. Hake beim Anbieter nach, wenn sie ausbleibt.',
                'Bestätigung fehlt', 'warnung', aktionen: ['bestaetigt', 'zuruecknehmen'],
            ),
            Stand::Bestaetigt => $v->endet_am < $heute
                ? new self('Beendet am '.Anzeige::datum($v->endet_am), 'Der Vertrag ist gekündigt und zählt nicht mehr zu den Kosten.', 'Beendet', aktionen: ['zuruecknehmen'], archiv: true)
                : new self('Endet am '.Anzeige::datum($v->endet_am), 'Die Kündigung ist bestätigt. Du musst nichts mehr tun.', 'Gekündigt', 'gut',
                    $v->endet_am, self::tage($heute, $v->endet_am), ['zuruecknehmen']),
        };
    }

    private static function laufend(Vertrag $v, CarbonImmutable $heute): self
    {
        $frist = Frist::fuer($v, $heute);
        $zusatz = $v->geprueft ? '' : ', ungeprüft';
        $basis = ['titel' => $frist->titel(), 'folge' => $frist->folge($v)];
        $laeuft = $v->geprueft ? ['status' => 'Läuft', 'farbe' => 'gut'] : ['status' => 'Frist ungeprüft', 'farbe' => 'warnung', 'pruefen' => true];

        if ($frist->art === Frist::FEHLT) {
            return new self(...$basis, status: 'Unvollständig', farbe: 'warnung', aktionen: ['kuendigen'], pruefen: true);
        }
        if ($frist->art === Frist::ABGELAUFEN) {
            return new self(...$basis, status: 'Abgelaufen', archiv: true);
        }
        if ($frist->art === Frist::ENDET) {
            return new self(...$basis, ...$laeuft, datum: $frist->ende, tage: $frist->tage);
        }
        if ($frist->art === Frist::JEDERZEIT) {
            return new self(...$basis, ...$laeuft, aktionen: ['kuendigen']);
        }

        $termin = ['datum' => $frist->kuendigenBis, 'tage' => $frist->tage, 'pruefen' => ! $v->geprueft];
        if ($v->behalten_frist?->equalTo($frist->kuendigenBis)) {
            return new self(...$basis, ...$termin, status: 'Bleibt'.$zusatz, farbe: $v->geprueft ? 'gut' : 'warnung', aktionen: ['kuendigen']);
        }
        if ($frist->tage > self::VORLAUF_TAGE) {
            return new self(...$basis, ...[...$laeuft, ...$termin], aktionen: ['kuendigen']);
        }
        $ruht = $v->spaeter_bis > $heute;

        return new self(...$basis, ...$termin,
            status: self::nochTage($frist->tage).$zusatz,
            farbe: $frist->tage <= self::DRINGEND_TAGE ? 'dringend' : 'warnung',
            aktionen: ['behalten', 'kuendigen', ...($ruht || ! self::spaeterBis($frist, $heute) ? [] : ['spaeter'])],
            entscheiden: ! $ruht);
    }

    private static function geplant(Vertrag $v, CarbonImmutable $heute): self
    {
        $aktionen = ['verschickt', 'zuruecknehmen'];
        if (! $bis = $v->kuendigung_frist) {
            return new self('Kündigung verschicken', Frist::fuer($v, $heute)->folge($v), 'Kündigung geplant', 'warnung', aktionen: $aktionen, pruefen: ! $v->geprueft);
        }
        if ($bis < $heute) {
            return new self('Kündigungstag '.Anzeige::datum($bis).' ist vorbei',
                'Hast du rechtzeitig gekündigt, trage es hier ein. Sonst nimm die Kündigung zurück, dann zeigt die Anwendung den nächsten Kündigungstag.',
                'Frist verpasst?', 'dringend', aktionen: $aktionen);
        }
        $tage = self::tage($heute, $bis);

        return new self('Kündigung verschicken', 'Sie muss bis '.Anzeige::datum($bis).' beim Anbieter sein'
            .($v->kuendigung_zum ? ', damit der Vertrag am '.Anzeige::datum($v->kuendigung_zum).' endet.' : '.'),
            self::nochTage($tage), $tage <= self::DRINGEND_TAGE ? 'dringend' : 'warnung', $bis, $tage, $aktionen, pruefen: ! $v->geprueft);
    }

    /** Wann nach „Später“ wieder gefragt wird: nach einer Woche, spätestens am Tag vor dem Kündigungstag */
    public static function spaeterBis(Frist $frist, CarbonImmutable $heute): ?CarbonImmutable
    {
        $bis = $heute->addDays(self::SPAETER_TAGE)->min($frist->kuendigenBis->subDay());

        return $bis > $heute ? $bis : null;
    }

    private static function tage(CarbonImmutable $von, CarbonImmutable $bis): int
    {
        return (int) round($von->diffInDays($bis));
    }

    private static function nochTage(int $tage): string
    {
        return $tage === 0 ? 'Letzter Tag heute' : 'Noch '.Anzeige::anzahl($tage, 'Tag', 'Tage');
    }
}
