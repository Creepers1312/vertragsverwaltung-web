# Projektnotizen für Claude Code

> **Das Repository ist öffentlich.** Keine echten Vertragsdaten, Namen, Adressen, Domains oder Zugangsdaten in Code, Tests,
> Bildern, Commits oder Pull Requests. Beispiele mit `example.com`, `example.test` und „Familie Muster“.

- Oberfläche, Doku, Commits und Pull Requests auf Deutsch, Anrede „du“, ohne Fachjargon.
- Fachbegriffe im Code auf Deutsch (`Mandant`, `Mitgliedschaft`, `Einladung`), Laravel-Begriffe bleiben englisch.
- Ein Entwicklungsschritt je Pull Request.
- **Trennung:** Alles Fachliche gehört zu einem Mandanten. Zugriffe laufen über `Mitgliedschaft $ich` (gesetzt von
  `HaushaltSetzen`) und `$ich->mandant->…()`, nie über eine ID aus der Anfrage allein. Für jede neue Route einen Test mit
  fremdem Haushalt ergänzen. Verträge immer über `$ich->vertraege()`, nie über `$mandant->vertraege()`,
  sonst werden private Verträge sichtbar. Tabellen mit Vertragsdaten bekommen zusätzlich Zeilenregeln in PostgreSQL
  (`app.mandant`, `app.person`, gesetzt mit `Zugriff::als()`). Hintergrundaufgaben rufen das je Person selbst auf und
  danach `Zugriff::niemand()`. Benachrichtigungen mit Vertragsdaten sind `ShouldBeEncrypted`.
- **Fristen** rechnet nur `App\Support\Frist`, jede Änderung dort mit einem Fall in `tests/Unit/FristTest.php`. Status und
  mögliche Schritte bestimmt `App\Support\Lage`. Änderungen am Vertrag mit `$vertrag->festhalten()` in den Verlauf schreiben.
- **Paperless-ngx** nur über `App\Support\Paperless`, immer mit dem Zugang einer bestimmten Person (`Paperless::fuer($ich)`). Den Zugang
  einer anderen Person nutzt allein die Vorschau eines verknüpften Dokuments. Neue Dateien gibt `HochladenController` direkt weiter,
  `DokumentAbholen` holt die Nummer nach. Vorhandene Dokumente nie ändern oder löschen, Schlüssel nie
  an die Oberfläche oder ins Protokoll geben. Jede Seite muss auch funktionieren, wenn Paperless-ngx fehlt oder ausfällt.
- **Icons** gehören dem Haushalt und liegen als kleines PNG in der Datenbank. Verkleinern und umwandeln macht der Browser (`Iconformular`),
  der Server nimmt nur PNG bis 128 px an. Wo ein Icon benutzt wird, nur über `$ich->vertraege()` zeigen.
- **Protokoll** nur über `App\Support\Protokoll`, nie mit Angaben zu Verträgen, eingegebenen Adressen oder Meldungstexten von Fehlern, denn Verwalter lesen mit.
- **Sicherungen:** Die Anwendung sieht den Ordner nicht. Sie stellt Aufträge in `sicherungsauftraege`, ausführen darf sie nur `docker/sichern.sh`.
  Sicherungen und Einträge ohne Mandant gehören zum Haushalt mit `$mandant->betreibt()`.
- **Datenbankrollen:** Migrationen laufen als Eigentümer (`einrichten`), die Anwendung als `<DB_USERNAME>_app` ohne
  Schema-Rechte und ohne `BYPASSRLS` (`app:datenbankrolle` gleicht die Rechte nach jeder Migration ab).
- **Anmeldung:** Nach einem richtigen Passwort immer `App\Support\Anmeldung::nachPasswort()`, nie `Auth::login()` direkt, sonst entfällt der zweite
  Faktor. Codes prüft nur `App\Support\ZweiterFaktor`. Jede Anmeldung hat einen Eintrag in `geraete`, geführt nur von `App\Support\Geraete`. Auch
  „Angemeldet bleiben“ hängt daran, die Spalte `users.remember_token` ist ohne Bedeutung.
- **Sprachen:** Der deutsche Text ist der Schlüssel: `__('Text :name', ['name' => …])` in PHP, `$t('Text :name', { name })` in Vorlagen, `t()` aus
  `sprache.js` im Skript. Immer ganze Sätze, nie zusammengesetzte, für Auszeichnung im Satz gibt es `Satz.vue`. Jeder Text braucht seine
  Übersetzung in `lang/en.json`, `SpracheTest` meldet fehlende und überflüssige. Eine weitere Sprache steht in `App\Support\Sprache::ALLE`.
  Verlauf und Protokoll bekommen den deutschen Text mit Platzhaltern (`$vertrag->festhalten('Dokument gelöst: :titel', [...])`), angezeigt wird mit
  `Satz::gespeichert()`. Datum, Uhrzeit und Beträge nur über `App\Support\Anzeige`. Befehle auf dem Server bleiben deutsch.
- **Content-Security-Policy** ohne `unsafe-inline`: keine Inline-Skripte, keine `style`-Attribute in Blade, nichts von fremden Servern.
- **Oberfläche:** Jede Seite beginnt mit `Seitenkopf` (bleibt beim Scrollen stehen), kurze Meldungen zeigt nur `Meldungen.vue` unten im Bild.
  Bis 760 px gilt die Ansicht fürs Smartphone: zuerst per CSS, `mobil` aus `mobil.js` nur, wenn andere Bausteine nötig sind.
  Schlicht halten: graue Flächen, Blau nur für den einen wichtigsten Knopf je Seite, Status als Punkt mit Text (`.stand`).
  In Zeilen und im Kopf eines Vertrags stehen nur Symbole (`Symbolknopf`): Bearbeiten, Löschen, drei Punkte. Alles Weitere liegt hinter den
  drei Punkten in einem `Blatt`. Vor jedem Entfernen kommt eine `Rueckfrage`.
  Lange Formulare bekommen eine `aktionsleiste`. Was unten fest steht, rechnet seine Höhe in `--unten` ein.
- **Einstellungen:** „Persönlich“ betrifft nur das eigene Konto und steht jeder Person offen, „Verwaltung“ sehen nur Verwalter (Middleware `verwalter`,
  für die ganze Installation zusätzlich `$mandant->betreibt()`). Seiten beginnen mit `Einstellungskopf`, neue Bereiche kommen dort in eine der
  beiden Gruppen und nie beides auf eine Seite.
- Benachrichtigungen mit Zugangslink sind `ShouldBeEncrypted`; solche Adressen stehen nicht im Zugriffsprotokoll.
- **E-Mails** beginnen immer mit `Mailversand::nachricht()`, nie mit `new MailMessage`, und ob Versand möglich ist, sagt `Mailversand::aktiv()`. Der
  Mailserver steht in `maileinstellungen`, sonst in der `.env`. Sein Passwort nie an die Oberfläche geben.
  Wer welche Erinnerung will, entscheidet `App\Support\Erinnerung`.
- Eingegebene Texte in E-Mails immer über `App\Support\Mailtext::sicher()`, die Vorlage versteht Markdown.
- Neue Einstellungen in `.env.example` und `docker-compose.yml` ergänzen; `deploy.sh` trägt sie bei Updates in die `.env` nach.
- Vor dem Pull Request: `vendor/bin/pint`, `vendor/bin/phpunit`, `npm run build`, bei Änderungen an der Oberfläche der Browser-Test.
