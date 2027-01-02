<?php

namespace App\Support;

use DateTimeInterface;

/**
 * Texte für Verlauf und Protokoll. Gespeichert wird der deutsche Text und daneben, woraus er entstanden ist,
 * damit ihn jede Person in ihrer eigenen Sprache lesen kann.
 */
final class Satz
{
    /** @param array<string, mixed> $werte Platzhalter mit Text, der unverändert bleibt, oder einem anderen Teil dieser Klasse */
    public static function satz(string $text, array $werte = []): array
    {
        return ['satz' => $text, 'werte' => $werte];
    }

    public static function datum(?DateTimeInterface $tag): array
    {
        return ['datum' => $tag?->format('Y-m-d')];
    }

    public static function euro(int $cent): array
    {
        return ['euro' => $cent];
    }

    public static function liste(array $teile): array
    {
        return ['liste' => array_values($teile)];
    }

    /** In der gerade geltenden Sprache */
    public static function zeigen(mixed $teil): string
    {
        return match (true) {
            ! is_array($teil) => (string) $teil,
            isset($teil['satz']) => __($teil['satz'], array_map(self::zeigen(...), $teil['werte'] ?? [])),
            isset($teil['datum']) => (string) Anzeige::datum(date_create_immutable($teil['datum']) ?: null),
            isset($teil['euro']) => Anzeige::euro($teil['euro']),
            isset($teil['liste']) => implode(', ', array_map(self::zeigen(...), $teil['liste'])),
            default => '',
        };
    }

    /** Die Fassung, die als Text in der Datenbank steht */
    public static function deutsch(array $teil): string
    {
        return Sprache::als('de', fn () => self::zeigen($teil));
    }

    /** Ein fester Text, der erst beim Anzeigen mit gespeichert() übersetzt wird */
    public static function text(string $text): string
    {
        return $text;
    }

    /**
     * Gespeicherten Text anzeigen. Ohne Vorlage (ältere Einträge und solche aus docker/sichern.sh) gelingt das nur bei Texten ohne
     * eingesetzte Angaben, sonst bleibt der deutsche.
     */
    public static function gespeichert(?string $text, ?array $vorlage = null): ?string
    {
        if ($vorlage) {
            return self::zeigen($vorlage);
        }
        $sprache = app()->getLocale();
        $texte = once(fn () => app('translator')->getLoader()->load($sprache, '*', '*'));

        return $texte[$text] ?? $text;
    }
}
