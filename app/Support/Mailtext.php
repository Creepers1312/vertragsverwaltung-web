<?php

namespace App\Support;

use Illuminate\Support\Str;

class Mailtext
{
    /**
     * Von Personen eingegebenen Text für E-Mails entschärfen. Die Vorlage versteht Markdown, sonst ließen sich
     * über Namen fremde Links und Bilder in unsere E-Mails einbauen.
     */
    public static function sicher(string $text): string
    {
        return Str::squish(strtr($text, ['[' => '(', ']' => ')', '<' => '', '>' => '', '`' => "'", '*' => '', '\\' => '']));
    }
}
