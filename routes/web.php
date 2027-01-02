<?php

use App\Http\Controllers\AnmeldungController;
use App\Http\Controllers\BenachrichtigungenController;
use App\Http\Controllers\DokumentController;
use App\Http\Controllers\EinladungController;
use App\Http\Controllers\EmailController;
use App\Http\Controllers\EntscheidungController;
use App\Http\Controllers\ErweitertController;
use App\Http\Controllers\GeraetController;
use App\Http\Controllers\HochladenController;
use App\Http\Controllers\IconController;
use App\Http\Controllers\KontoController;
use App\Http\Controllers\KostenController;
use App\Http\Controllers\MailserverController;
use App\Http\Controllers\PaperlessController;
use App\Http\Controllers\PasswortController;
use App\Http\Controllers\PersonenController;
use App\Http\Controllers\VertragController;
use App\Http\Controllers\ZweiterFaktorController;
use Illuminate\Support\Facades\Route;

// Nur Zahlen, die in die Datenbankspalte passen, sonst 404
$id = '[0-9]{1,18}';

Route::middleware('guest')->group(function () {
    Route::get('/anmelden', [AnmeldungController::class, 'zeigen'])->name('login');
    Route::post('/anmelden', [AnmeldungController::class, 'anmelden']);
    Route::get('/anmelden/code', [AnmeldungController::class, 'code'])->name('anmelden.code');
    Route::post('/anmelden/code', [AnmeldungController::class, 'codePruefen']);
    Route::get('/passwort-vergessen', [PasswortController::class, 'vergessen'])->name('passwort.vergessen');
    Route::post('/passwort-vergessen', [PasswortController::class, 'linkSenden'])->middleware('throttle:zugang');
    Route::get('/passwort-neu/{token}', [PasswortController::class, 'neu'])->name('password.reset');
    Route::post('/passwort-neu', [PasswortController::class, 'speichern'])->middleware('throttle:zugang');
    Route::get('/einladung/{token}', [EinladungController::class, 'zeigen'])->name('einladung.zeigen');
    Route::post('/einladung/{token}', [EinladungController::class, 'annehmen'])->middleware('throttle:zugang');
});

// Mit und ohne Anmeldung, der Link kommt per E-Mail
Route::get('/email-bestaetigen/{token}', [EmailController::class, 'zeigen'])->name('email.zeigen');
Route::post('/email-bestaetigen/{token}', [EmailController::class, 'bestaetigen'])->middleware('throttle:zugang');

Route::middleware(['auth', 'auth.session', 'geraet', 'haushalt'])->group(function () use ($id) {
    Route::post('/abmelden', [AnmeldungController::class, 'abmelden']);
    Route::get('/', [VertragController::class, 'uebersicht'])->name('uebersicht');

    Route::get('/kosten', [KostenController::class, 'zeigen']);
    Route::get('/vertraege/tabelle', [KostenController::class, 'tabelle']);
    Route::get('/termine', [VertragController::class, 'termine']);
    Route::get('/vertraege', [VertragController::class, 'index'])->name('vertraege');
    Route::get('/vertraege/neu', [VertragController::class, 'neu']);
    Route::post('/vertraege', [VertragController::class, 'anlegen']);
    Route::get('/vertraege/dokumente', [DokumentController::class, 'finden'])->name('dokumente');
    Route::get('/vertraege/papierkorb', [VertragController::class, 'papierkorb']);
    Route::get('/vertraege/icons', [IconController::class, 'index']);
    Route::post('/vertraege/icons', [IconController::class, 'anlegen']);
    Route::prefix('/vertraege/icons/{icon}')->where(['icon' => $id])->group(function () {
        Route::put('/', [IconController::class, 'speichern']);
        Route::delete('/', [IconController::class, 'loeschen']);
        Route::get('/bild', [IconController::class, 'bild']);
    });
    Route::prefix('/vertraege/{vertrag}')->where(['vertrag' => $id])->group(function () {
        Route::get('/', [VertragController::class, 'zeigen'])->name('vertrag');
        Route::get('/bearbeiten', [VertragController::class, 'bearbeiten']);
        Route::put('/', [VertragController::class, 'speichern']);
        Route::put('/geprueft', [VertragController::class, 'geprueft']);
        Route::get('/dokumente', [DokumentController::class, 'finden']);
        Route::post('/dokumente', [DokumentController::class, 'verknuepfen']);
        Route::get('/hochladen', [HochladenController::class, 'zeigen']);
        Route::post('/hochladen', [HochladenController::class, 'hochladen'])->middleware('throttle:30,1');
        Route::put('/dokumente/{dokument}', [DokumentController::class, 'rolle'])->where('dokument', '[0-9]{1,18}');
        Route::delete('/dokumente/{dokument}', [DokumentController::class, 'loesen'])->where('dokument', '[0-9]{1,18}');
        Route::get('/dokumente/{dokument}/ansehen', [DokumentController::class, 'ansehen'])->where('dokument', '[0-9]{1,18}');
        Route::put('/entscheidung', EntscheidungController::class);
        Route::delete('/', [VertragController::class, 'loeschen']);
        Route::put('/wiederherstellen', [VertragController::class, 'wiederherstellen']);
        Route::delete('/endgueltig', [VertragController::class, 'endgueltig']);
    });

    Route::inertia('/paperless/fehler', 'Vertraege/Dokumentfehler')->name('paperless.fehler');
    Route::prefix('/paperless/{nummer}')->where(['nummer' => $id])->group(function () {
        Route::get('/ansehen', [DokumentController::class, 'ansehenVorab']);
        Route::match(['put', 'delete'], '/ausblenden', [DokumentController::class, 'ausblenden']);
    });

    // Persönlich: für jede Person, immer nur das eigene Konto
    Route::get('/einstellungen/paperless', [PaperlessController::class, 'zeigen']);
    Route::put('/einstellungen/paperless/zugang', [PaperlessController::class, 'verbinden'])->middleware('throttle:zugang');
    Route::delete('/einstellungen/paperless/zugang', [PaperlessController::class, 'trennen']);
    Route::get('/einstellungen', [KontoController::class, 'zeigen'])->name('einstellungen');
    Route::put('/einstellungen/profil', [KontoController::class, 'profil']);
    Route::put('/einstellungen/passwort', [KontoController::class, 'passwort'])->middleware('throttle:zugang');
    Route::put('/einstellungen/email', [EmailController::class, 'aendern'])->middleware('throttle:zugang');
    Route::delete('/einstellungen/email', [EmailController::class, 'abbrechen']);
    Route::delete('/einstellungen/geraete', [GeraetController::class, 'andereAbmelden']);
    Route::delete('/einstellungen/geraete/{geraet}', [GeraetController::class, 'abmelden'])->where('geraet', $id);
    Route::get('/einstellungen/zweiter-faktor', [ZweiterFaktorController::class, 'zeigen'])->name('faktor');
    Route::middleware('throttle:zugang')->group(function () {
        Route::post('/einstellungen/zweiter-faktor', [ZweiterFaktorController::class, 'beginnen']);
        Route::put('/einstellungen/zweiter-faktor', [ZweiterFaktorController::class, 'bestaetigen']);
        Route::post('/einstellungen/zweiter-faktor/ersatzcodes', [ZweiterFaktorController::class, 'ersatzcodes']);
        Route::delete('/einstellungen/zweiter-faktor', [ZweiterFaktorController::class, 'ausschalten']);
    });
    Route::get('/einstellungen/benachrichtigungen', [BenachrichtigungenController::class, 'zeigen']);
    Route::put('/einstellungen/erinnerungen', [BenachrichtigungenController::class, 'erinnerungen']);
    Route::put('/einstellungen/sprache', [KontoController::class, 'sprache']);
    Route::put('/einstellungen/darstellung', [KontoController::class, 'darstellung']);

    // Verwaltung: Haushalt und System
    Route::middleware('verwalter')->group(function () use ($id) {
        Route::get('/einstellungen/haushalt', [PersonenController::class, 'zeigen'])->name('haushalt');
        Route::get('/einstellungen/erweitert', [ErweitertController::class, 'zeigen']);
        Route::middleware('throttle:sicherung')->group(function () {
            Route::post('/einstellungen/sicherungen', [ErweitertController::class, 'sichern']);
            Route::delete('/einstellungen/sicherungen', [ErweitertController::class, 'loeschen']);
            Route::put('/einstellungen/sicherungen/aufbewahrung', [ErweitertController::class, 'aufbewahrung']);
        });
        Route::get('/einstellungen/mailserver', [MailserverController::class, 'zeigen']);
        Route::middleware('throttle:mailserver')->group(function () {
            Route::put('/einstellungen/mailserver', [MailserverController::class, 'speichern']);
            Route::delete('/einstellungen/mailserver', [MailserverController::class, 'verwerfen']);
            Route::post('/einstellungen/mailserver/test', [MailserverController::class, 'testen']);
        });
        Route::get('/einstellungen/paperless/anbindung', [PaperlessController::class, 'anbindung']);
        Route::put('/einstellungen/paperless/adresse', [PaperlessController::class, 'adresse']);
        Route::put('/einstellungen/paperless/erkennung', [PaperlessController::class, 'erkennung']);
        Route::put('/haushalt', [PersonenController::class, 'umbenennen']);
        Route::post('/personen/einladungen', [PersonenController::class, 'einladen'])->middleware('throttle:zugang');
        Route::delete('/personen/einladungen/{einladung}', [PersonenController::class, 'zurueckziehen'])->where('einladung', $id);
        Route::put('/personen/{mitgliedschaft}', [PersonenController::class, 'rolle'])->where('mitgliedschaft', $id);
        Route::delete('/personen/{mitgliedschaft}', [PersonenController::class, 'entfernen'])->where('mitgliedschaft', $id);
    });
});
