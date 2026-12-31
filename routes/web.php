<?php

use App\Http\Controllers\AnmeldungController;
use App\Http\Controllers\EinladungController;
use App\Http\Controllers\EntscheidungController;
use App\Http\Controllers\KontoController;
use App\Http\Controllers\PasswortController;
use App\Http\Controllers\PersonenController;
use App\Http\Controllers\VertragController;
use Illuminate\Support\Facades\Route;

// Nur Zahlen, die in die Datenbankspalte passen, sonst 404
$id = '[0-9]{1,18}';

Route::middleware('guest')->group(function () {
    Route::get('/anmelden', [AnmeldungController::class, 'zeigen'])->name('login');
    Route::post('/anmelden', [AnmeldungController::class, 'anmelden']);
    Route::get('/passwort-vergessen', [PasswortController::class, 'vergessen'])->name('passwort.vergessen');
    Route::post('/passwort-vergessen', [PasswortController::class, 'linkSenden'])->middleware('throttle:zugang');
    Route::get('/passwort-neu/{token}', [PasswortController::class, 'neu'])->name('password.reset');
    Route::post('/passwort-neu', [PasswortController::class, 'speichern'])->middleware('throttle:zugang');
    Route::get('/einladung/{token}', [EinladungController::class, 'zeigen'])->name('einladung.zeigen');
    Route::post('/einladung/{token}', [EinladungController::class, 'annehmen'])->middleware('throttle:zugang');
});

Route::middleware(['auth', 'auth.session', 'haushalt'])->group(function () use ($id) {
    Route::post('/abmelden', [AnmeldungController::class, 'abmelden']);
    Route::get('/', [VertragController::class, 'uebersicht'])->name('uebersicht');

    Route::get('/termine', [VertragController::class, 'termine']);
    Route::get('/vertraege', [VertragController::class, 'index'])->name('vertraege');
    Route::get('/vertraege/neu', [VertragController::class, 'neu']);
    Route::post('/vertraege', [VertragController::class, 'anlegen']);
    Route::get('/vertraege/papierkorb', [VertragController::class, 'papierkorb']);
    Route::prefix('/vertraege/{vertrag}')->where(['vertrag' => $id])->group(function () {
        Route::get('/', [VertragController::class, 'zeigen'])->name('vertrag');
        Route::get('/bearbeiten', [VertragController::class, 'bearbeiten']);
        Route::put('/', [VertragController::class, 'speichern']);
        Route::put('/geprueft', [VertragController::class, 'geprueft']);
        Route::put('/entscheidung', EntscheidungController::class);
        Route::delete('/', [VertragController::class, 'loeschen']);
        Route::put('/wiederherstellen', [VertragController::class, 'wiederherstellen']);
        Route::delete('/endgueltig', [VertragController::class, 'endgueltig']);
    });

    Route::get('/einstellungen', [KontoController::class, 'zeigen'])->name('einstellungen');
    Route::get('/einstellungen/haushalt', [PersonenController::class, 'zeigen'])->name('haushalt');
    Route::put('/einstellungen/profil', [KontoController::class, 'profil']);
    Route::put('/einstellungen/passwort', [KontoController::class, 'passwort'])->middleware('throttle:zugang');
    Route::put('/einstellungen/erinnerungen', [KontoController::class, 'erinnerungen']);
    Route::put('/einstellungen/darstellung', [KontoController::class, 'darstellung']);

    Route::middleware('verwalter')->group(function () use ($id) {
        Route::put('/haushalt', [PersonenController::class, 'umbenennen']);
        Route::post('/personen/einladungen', [PersonenController::class, 'einladen'])->middleware('throttle:zugang');
        Route::delete('/personen/einladungen/{einladung}', [PersonenController::class, 'zurueckziehen'])->where('einladung', $id);
        Route::put('/personen/{mitgliedschaft}', [PersonenController::class, 'rolle'])->where('mitgliedschaft', $id);
        Route::delete('/personen/{mitgliedschaft}', [PersonenController::class, 'entfernen'])->where('mitgliedschaft', $id);
    });
});
