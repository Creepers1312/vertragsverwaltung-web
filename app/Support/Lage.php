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
                __('Bestätigung steht aus'),
                ($v->kuendigung_zum
                    ? __('Am :tag verschickt, gekündigt zum :ende.', ['tag' => Anzeige::datum($v->verschickt_am), 'ende' => Anzeige::datum($v->kuendigung_zum)])
                    : __('Am :tag verschickt.', ['tag' => Anzeige::datum($v->verschickt_am)]))
                    .' '.__('Ohne Bestätigung ist unklar, ob die Kündigung gilt. Hake beim Anbieter nach, wenn sie ausbleibt.'),
                __('Bestätigung fehlt'), 'warnung', aktionen: ['bestaetigt', 'zuruecknehmen'],
            ),
            Stand::Bestaetigt => $v->endet_am < $heute
                ? new self(__('Beendet am :tag', ['tag' => Anzeige::datum($v->endet_am)]), __('Der Vertrag ist gekündigt und zählt nicht mehr zu den Kosten.'), __('Beendet'), aktionen: ['zuruecknehmen'], archiv: true)
                : new self(__('Endet am :tag', ['tag' => Anzeige::datum($v->endet_am)]), __('Die Kündigung ist bestätigt. Du musst nichts mehr tun.'), __('Gekündigt'), 'gut',
                    $v->endet_am, self::tage($heute, $v->endet_am), ['zuruecknehmen']),
        };
    }

    private static function laufend(Vertrag $v, CarbonImmutable $heute): self
    {
        $frist = Frist::fuer($v, $heute);
        $basis = ['titel' => $frist->titel(), 'folge' => $frist->folge($v)];
        $laeuft = $v->geprueft ? ['status' => __('Läuft'), 'farbe' => 'gut'] : ['status' => __('Frist ungeprüft'), 'farbe' => 'warnung', 'pruefen' => true];

        if ($frist->art === Frist::FEHLT) {
            return new self(...$basis, status: __('Unvollständig'), farbe: 'warnung', aktionen: ['kuendigen'], pruefen: true);
        }
        if ($frist->art === Frist::ABGELAUFEN) {
            return new self(...$basis, status: __('Abgelaufen'), archiv: true);
        }
        if ($frist->art === Frist::ENDET) {
            return new self(...$basis, ...$laeuft, datum: $frist->ende, tage: $frist->tage);
        }
        if ($frist->art === Frist::JEDERZEIT) {
            return new self(...$basis, ...$laeuft, aktionen: ['kuendigen']);
        }

        $termin = ['datum' => $frist->kuendigenBis, 'tage' => $frist->tage, 'pruefen' => ! $v->geprueft];
        if ($v->behalten_frist?->equalTo($frist->kuendigenBis)) {
            return new self(...$basis, ...$termin, status: $v->geprueft ? __('Bleibt') : __('Bleibt, ungeprüft'), farbe: $v->geprueft ? 'gut' : 'warnung', aktionen: ['kuendigen']);
        }
        if ($frist->tage > self::VORLAUF_TAGE) {
            return new self(...$basis, ...[...$laeuft, ...$termin], aktionen: ['kuendigen']);
        }
        $ruht = $v->spaeter_bis > $heute;

        return new self(...$basis, ...$termin,
            status: $v->geprueft ? self::nochTage($frist->tage) : __(':status, ungeprüft', ['status' => self::nochTage($frist->tage)]),
            farbe: $frist->tage <= self::DRINGEND_TAGE ? 'dringend' : 'warnung',
            aktionen: ['behalten', 'kuendigen', ...($ruht || ! self::spaeterBis($frist, $heute) ? [] : ['spaeter'])],
            entscheiden: ! $ruht);
    }

    private static function geplant(Vertrag $v, CarbonImmutable $heute): self
    {
        $aktionen = ['verschickt', 'zuruecknehmen'];
        if (! $bis = $v->kuendigung_frist) {
            return new self(__('Kündigung verschicken'), Frist::fuer($v, $heute)->folge($v), __('Kündigung geplant'), 'warnung', aktionen: $aktionen, pruefen: ! $v->geprueft);
        }
        if ($bis < $heute) {
            return new self(__('Kündigungstag :tag ist vorbei', ['tag' => Anzeige::datum($bis)]),
                __('Hast du rechtzeitig gekündigt, trage es hier ein. Sonst nimm die Kündigung zurück, dann zeigt die Anwendung den nächsten Kündigungstag.'),
                __('Frist verpasst?'), 'dringend', aktionen: $aktionen);
        }
        $tage = self::tage($heute, $bis);

        return new self(__('Kündigung verschicken'), $v->kuendigung_zum
            ? __('Sie muss bis :tag beim Anbieter sein, damit der Vertrag am :ende endet.', ['tag' => Anzeige::datum($bis), 'ende' => Anzeige::datum($v->kuendigung_zum)])
            : __('Sie muss bis :tag beim Anbieter sein.', ['tag' => Anzeige::datum($bis)]),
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
        return $tage === 0 ? __('Letzter Tag heute') : __('Noch :dauer', ['dauer' => Anzeige::anzahl($tage, 'Tag', 'Tage')]);
    }
}
