<?php

namespace Tests\Unit;

use App\Models\Vertrag;
use App\Support\Frist;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;

class FristTest extends TestCase
{
    private function frist(array $angaben, string $heute): Frist
    {
        return Frist::fuer(new Vertrag($angaben + ['frist_einheit' => 'monate']), CarbonImmutable::parse($heute, 'UTC'));
    }

    #[DataProvider('faelle')]
    public function test_kuendigungstag(array $angaben, string $heute, string $art, ?string $bis, ?string $ende): void
    {
        $f = $this->frist($angaben, $heute);
        $this->assertSame([$art, $bis, $ende], [$f->art, $f->kuendigenBis?->toDateString(), $f->ende?->toDateString()]);
    }

    public static function faelle(): array
    {
        $jahr = ['laufzeit_monate' => 12, 'danach' => 'verlaengert', 'verlaengerung_monate' => 12];
        $v = $jahr + ['beginn' => '2019-04-01', 'frist_wert' => 3];
        $u = ['beginn' => '2025-06-10', 'laufzeit_monate' => 24, 'danach' => 'unbefristet', 'frist_wert' => 1];

        return [
            'Kündigungstag heute zählt noch' => [$v, '2026-12-31', 'datum', '2026-12-31', '2027-03-31'],
            'einen Tag später gilt das nächste Jahr' => [$v, '2027-01-01', 'datum', '2027-12-31', '2028-03-31'],
            'Monatsende fehlt im Februar' => [['beginn' => '2025-08-31', 'laufzeit_monate' => 6, 'danach' => 'endet'], '2025-09-01', 'endet', null, '2026-02-28'],
            'Schaltjahr' => [['beginn' => '2024-02-29', 'frist_wert' => 1] + $jahr, '2024-03-01', 'datum', '2025-01-31', '2025-02-28'],
            'Schaltjahr verschiebt spätere Jahre nicht' => [['beginn' => '2024-02-29', 'frist_wert' => 1] + $jahr, '2027-03-01', 'datum', '2028-01-28', '2028-02-28'],
            'Rückrechnen auf kurzen Monat nimmt den früheren Tag' => [['beginn' => '2025-05-31', 'frist_wert' => 3] + $jahr, '2025-06-01', 'datum', '2026-02-27', '2026-05-30'],
            'Frist in Wochen' => [['beginn' => '2026-01-01', 'frist_wert' => 6, 'frist_einheit' => 'wochen'] + $jahr, '2026-02-01', 'datum', '2026-11-19', '2026-12-31'],
            'Frist in Tagen' => [['beginn' => '2026-01-01', 'frist_wert' => 14, 'frist_einheit' => 'tage'] + $jahr, '2026-02-01', 'datum', '2026-12-17', '2026-12-31'],
            'Mindestlaufzeit läuft noch' => [$u, '2026-12-31', 'datum', '2027-05-09', '2027-06-09'],
            'danach jederzeit' => [$u, '2027-05-10', 'jederzeit', null, '2027-06-10'],
            'jederzeit am Monatsende' => [$u, '2028-01-30', 'jederzeit', null, '2028-02-29'],
            'ohne Mindestlaufzeit und Beginn' => [['laufzeit_monate' => 0, 'danach' => 'unbefristet', 'frist_wert' => 3], '2026-12-31', 'jederzeit', null, '2027-03-31'],
            'eingetragenes Ende hat Vorrang' => [['laufzeit_ende' => '2027-12-31'] + $v, '2026-12-31', 'datum', '2027-09-30', '2027-12-31'],
            'eingetragenes Ende liegt zurück' => [['laufzeit_ende' => '2025-12-31'] + $v, '2026-12-31', 'datum', '2027-09-30', '2027-12-31'],
            'letzter Tag läuft noch' => [['laufzeit_ende' => '2026-12-31', 'danach' => 'endet'], '2026-12-31', 'endet', null, '2026-12-31'],
            'abgelaufen' => [['laufzeit_ende' => '2026-12-30', 'danach' => 'endet'], '2026-12-31', 'abgelaufen', null, '2026-12-30'],
            'Mindestlaufzeit bis zum Quartalsende' => [['stichtag' => 'quartal'] + $u, '2026-12-31', 'datum', '2027-05-31', '2027-06-30'],
            'nur zum Monatsende' => [['laufzeit_monate' => 0, 'danach' => 'unbefristet', 'frist_wert' => 3, 'stichtag' => 'monat'], '2027-01-15', 'jederzeit', '2027-01-31', '2027-04-30'],
            'nur zum Monatsende, letzter Tag' => [['laufzeit_monate' => 0, 'danach' => 'unbefristet', 'frist_wert' => 3, 'stichtag' => 'monat'], '2027-01-31', 'jederzeit', '2027-01-31', '2027-04-30'],
            'nur zum Quartalsende' => [['laufzeit_monate' => 0, 'danach' => 'unbefristet', 'frist_wert' => 6, 'frist_einheit' => 'wochen', 'stichtag' => 'quartal'], '2027-02-18', 'jederzeit', '2027-05-19', '2027-06-30'],
            'nur zum Jahresende' => [['laufzeit_monate' => 0, 'danach' => 'unbefristet', 'frist_wert' => 1, 'stichtag' => 'jahr'], '2027-12-01', 'jederzeit', '2028-11-30', '2028-12-31'],
            'keine Frist' => [['beginn' => '2026-01-01', 'frist_wert' => 0] + $jahr, '2026-06-01', 'datum', '2026-12-31', '2026-12-31'],
        ];
    }

    public function test_fehlende_angaben_werden_benannt(): void
    {
        $this->assertSame(['Vertragsbeginn', 'Mindestlaufzeit', 'Verhalten nach der Laufzeit', 'Kündigungsfrist'], $this->frist([], '2026-12-31')->fehlend);
        $this->assertSame(['Verlängerung'], $this->frist(['beginn' => '2026-01-01', 'laufzeit_monate' => 12, 'danach' => 'verlaengert', 'frist_wert' => 1], '2026-12-31')->fehlend);
    }

    /** Eine Kündigung am genannten Tag wahrt die Frist, eine am Tag danach nicht mehr */
    public function test_kuendigungstag_ist_genau_der_letzte_moegliche(): void
    {
        for ($i = 0; $i < 800; $i++) {
            $beginn = CarbonImmutable::parse('2023-01-01', 'UTC')->addDays($i);
            foreach ([1, 3] as $monate) {
                $f = $this->frist(['beginn' => $beginn->toDateString(), 'laufzeit_monate' => 12, 'danach' => 'unbefristet', 'frist_wert' => $monate], $beginn->toDateString());
                $endeBei = fn (CarbonImmutable $zugang) => $this->frist(['laufzeit_monate' => 0, 'danach' => 'unbefristet', 'frist_wert' => $monate], $zugang->toDateString())->ende;
                $this->assertTrue($endeBei($f->kuendigenBis) <= $f->ende, "zu spät: {$beginn->toDateString()}");
                $this->assertTrue($endeBei($f->kuendigenBis->addDay()) > $f->ende, "zu früh: {$beginn->toDateString()}");
            }
        }
    }
}
