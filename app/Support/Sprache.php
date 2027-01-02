<?php

namespace App\Support;

use Closure;
use Illuminate\Http\Request;

/**
 * Sprachen der Oberfläche und der E-Mails. Der deutsche Text ist zugleich der Schlüssel, Übersetzungen stehen in lang/<Sprache>.json.
 * Eine weitere Sprache braucht hier einen Eintrag, diese Datei und lang/<Sprache>/validation.php. Ob etwas fehlt, prüft SpracheTest.
 */
final class Sprache
{
    /** Die erste gilt, wenn der Browser keine davon wünscht */
    public const ALLE = [
        'de' => ['name' => 'Deutsch', 'datum' => 'd.m.Y', 'zeit' => 'H:i \U\h\r', 'komma' => ',', 'tausender' => '.', 'euro' => "%s\u{a0}€", 'trenner' => ';'],
        'en' => ['name' => 'English', 'datum' => 'j M Y', 'zeit' => 'H:i', 'komma' => '.', 'tausender' => ',', 'euro' => '€%s', 'trenner' => ','],
    ];

    /** Die Sprache der angemeldeten Person, sonst die des Browsers */
    public static function fuer(Request $request): string
    {
        return ($request->hasSession() ? $request->user()?->sprache : null) ?? $request->getPreferredLanguage(array_keys(self::ALLE));
    }

    /** Schreibweise von Daten und Zahlen in der gerade geltenden Sprache */
    public static function angabe(string $name): string
    {
        return (self::ALLE[app()->getLocale()] ?? self::ALLE['de'])[$name];
    }

    /** @return array<string, string> Kürzel und Name in der eigenen Sprache */
    public static function namen(): array
    {
        return array_map(fn (array $s) => $s['name'], self::ALLE);
    }

    /** Etwas in einer anderen Sprache ausführen, zum Beispiel eine E-Mail für eine andere Person vorbereiten */
    public static function als(string $sprache, Closure $aufgabe): mixed
    {
        $vorher = app()->getLocale();
        try {
            app()->setLocale($sprache);

            return $aufgabe();
        } finally {
            app()->setLocale($vorher);
        }
    }
}
