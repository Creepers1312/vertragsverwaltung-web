# Vertragsverwaltung

Quelloffene, selbst gehostete Vertragsverwaltung für Haushalte. Sie soll rechtzeitig zeigen, welche Verträge eine
Entscheidung brauchen und was passiert, wenn niemand handelt. Paperless-ngx lässt sich anbinden, ist aber nicht nötig.

> **Stand:** Verträge lassen sich erfassen, auch privat. Die Anwendung berechnet den letzten Kündigungstag, begleitet
> Kündigungen bis zur Bestätigung, erinnert per E-Mail, verknüpft Dokumente aus Paperless-ngx
> und legt neue dort ab.

## Installation

Voraussetzung ist ein Linux-Server mit Git. Docker installiert das Skript auf Debian und Ubuntu auf Wunsch mit.

```bash
git clone https://github.com/Creepers1312/vertragsverwaltung-web.git /opt/vertragsverwaltung
cd /opt/vertragsverwaltung
./deploy.sh
```

Das Skript fragt Name des Haushalts, E-Mail-Adresse, Port, Adresse und Mailserver ab. Am Ende zeigt es einen Link, über den
du deinen Zugang einrichtest. Weitere Personen lädst du danach unter **Einstellungen → Verwaltung** ein.

**Bewahre eine Kopie der Datei `.env` getrennt von den Sicherungen auf.** Sie enthält den Schlüssel `APP_KEY`, ohne den
verschlüsselte Angaben nicht mehr lesbar sind.

## Betrieb

| Befehl | Wirkung |
| --- | --- |
| `./deploy.sh` | Update: Sicherung, neuer Code, neu bauen, Datenbank anpassen, starten |
| `./deploy.sh config` | Port, Adresse und Reverse Proxy ändern |
| `./deploy.sh backup` | Datenbank jetzt sichern (Ordner `backups`) |
| `./deploy.sh restore DATEI` | Sicherung zurückspielen, der aktuelle Stand wird vorher gesichert |
| `./deploy.sh zugang E-MAIL` | Link für ein neues Passwort anzeigen, wenn keine E-Mail ankommt |
| `./deploy.sh faktor-aus E-MAIL` | Zweiten Faktor ausschalten, wenn Gerät und Ersatzcodes verloren sind |
| `./deploy.sh mail-test E-MAIL` | Mailversand prüfen |
| `./deploy.sh status`, `logs`, `stop` | Zustand, Protokolle, Anhalten |

Vor jedem Update entsteht automatisch eine Sicherung. Dazu sichert der Dienst `sicherung` die Datenbank
jeden Tag ab 3 Uhr in den Ordner `backups` und behält die letzten 30 Sicherungen. War der Server aus, holt er es nach. Den Ordner
änderst du in der `.env` mit `BACKUP_DIR`, die Anzahl in der Anwendung unter **Einstellungen → Verwaltung → Erweitert**. Bleibt die Sicherung länger als zwei Tage aus, sehen
Verwalter das in der Übersicht. Hast du früher selbst einen Eintrag in `/etc/cron.d` angelegt, kannst du ihn löschen.

Die Sicherungen liegen auf demselben Server. **Kopiere sie regelmäßig auf ein anderes Gerät**, sonst sind sie bei einem defekten
Datenträger mit verloren. Dokumente aus Paperless-ngx sind nicht enthalten, die sicherst du dort.

**Einstellungen:** Unter **Persönlich** regelt jede Person ihr Konto, ihre Benachrichtigungen und ihren Zugang zu Paperless-ngx. Den Bereich
**Verwaltung** sehen nur Verwalter: Haushalt und Personen, die Anbindung an Paperless-ngx, den E-Mail-Versand und „Erweitert“.

Unter **Einstellungen → Verwaltung → Erweitert** legst du Sicherungen an, löschst alte und siehst das Protokoll der letzten
90 Tage: Anmeldungen, Änderungen an Personen und Einstellungen, verschickte E-Mails, Sicherungen und Fehler. Angaben zu Verträgen stehen nicht
im Protokoll, weil ein Vertrag privat sein kann. Aus demselben Grund lassen sich Sicherungen nicht herunterladen. Zurückspielen geht nur auf dem
Server mit `./deploy.sh restore`, die ausführlichen Meldungen zeigt `./deploy.sh logs`.

**Zweiter Faktor:** Jede Person kann unter **Einstellungen** einen zweiten Faktor einschalten. Die Anmeldung fragt dann zusätzlich nach
einem Code aus einer Authenticator-App. Dafür muss die Uhrzeit des Servers stimmen. Für den Notfall gibt es acht Ersatzcodes. Sind auch
die weg, hilft `./deploy.sh faktor-aus E-MAIL`.

**Sprache:** Unter **Einstellungen → Mein Konto** wählt jede Person Deutsch oder Englisch, für die Oberfläche und die eigenen E-Mails.
Voreingestellt ist Deutsch. Ohne Anmeldung und beim Annehmen einer Einladung zählt die Sprache des Browsers. Was ihr selbst eintragt,
bleibt, wie es ist. `deploy.sh` und seine Ausgaben gibt es nur auf Deutsch.

**E-Mail-Adresse und Geräte:** Unter **Einstellungen** ändert jede Person die Adresse, mit der sie sich anmeldet. Sie gilt, sobald der Link in der
E-Mail an die neue Adresse bestätigt ist. Ohne Mailserver gilt sie sofort. Dort stehen auch alle angemeldeten Geräte, zum Beispiel
um ein verlorenes Handy abzumelden. Gespeichert werden dazu nur Browser, Betriebssystem und Zeitpunkt.

**Sicherheits-Updates:** `./deploy.sh` holt jedes Mal auch die neuen Updates für das Betriebssystem im Container und für PostgreSQL. Führe
es deshalb etwa einmal im Monat aus, auch wenn es keine neue Version gibt.

**Reverse Proxy:** Für den Alltag gehört HTTPS davor. Läuft der Proxy (zum Beispiel Nginx Proxy Manager oder Traefik) auf demselben
Server in Docker, wähle die Betriebsart `proxy`. Ziel ist dann `http://vertragsverwaltung-web:8080`. Läuft er auf einem anderen
Rechner, wähle `port` und gib dessen IP-Adresse an.

## So rechnet die Anwendung

Ein neuer Vertrag entsteht in fünf Schritten: Vertragsart, Vertrag, Laufzeit, Weiteres und Prüfen. Ein Balken oben zeigt, wie weit du bist, und
führt auch direkt zu einem Schritt. Pflicht sind nur Vertragsart und Name. Zum Bearbeiten steht weiterhin alles auf einer Seite.

Aus Beginn, Mindestlaufzeit, Verlängerung und Kündigungsfrist entsteht der letzte Tag, an dem die Kündigung beim Anbieter sein
muss. Beispiel: Beginn 01.04.2019, 12 Monate, Verlängerung um 12 Monate, Frist 3 Monate. Die Laufzeit endet am 31.03., die
Kündigung muss am 31.12. da sein. Fällt ein Monatsende auf einen kürzeren Monat, gilt der frühere, sichere Tag. Die Berechnung
ist eine Hilfe und keine Rechtsberatung, maßgeblich ist der Vertrag. Sonderkündigungsrechte berücksichtigt sie nicht.

**Entscheidungen** stehen ab 90 Tagen vor dem Kündigungstag in der Übersicht. „Behalten“ gilt bis zum nächsten Kündigungstag,
„Später“ fragt nach einer Woche wieder, spätestens am Tag vor der Frist. Die Anwendung verschickt keine Kündigungen, sie hält
fest, wann du sie verschickt hast und ob der Anbieter sie bestätigt hat.

**Erinnerungen** kommen einmal am Tag ab 7 Uhr als eine gesammelte E-Mail, voreingestellt 60, 30, 7 und 1 Tag vor einer Frist.
Fehlt nach einer verschickten Kündigung die Bestätigung, erinnert die Anwendung alle zwei Wochen. Jede Person wählt unter
**Einstellungen → Benachrichtigungen** selbst, welche E-Mails sie bekommt und ab wie viel Uhr. War der Server aus, holt die
Anwendung die Prüfung nach. Nötig ist ein Mailserver.

**Mailserver:** Ein Verwalter trägt ihn unter **Einstellungen → Verwaltung → E-Mail-Versand** ein und schickt sich dort eine Test-E-Mail. Die
Angaben nennt dir dein E-Mail-Anbieter, das Passwort wird verschlüsselt gespeichert. Bei mehreren Haushalten kann das nur der zuerst
eingerichtete. Bis dahin gilt, was bei `./deploy.sh config` angegeben wurde. Danach hat die Einstellung in der Anwendung Vorrang.

**Kosten** zeigt den Monatsschnitt je Vertragsart und die voraussichtlichen Zahlungen der nächsten zwölf Monate. Den Zahlungsmonat
schätzt die Anwendung aus dem Vertragsbeginn. Unter **Verträge** lädst du alle Verträge, die du sehen darfst, als Tabelle (CSV)
für Excel oder LibreOffice herunter.

**Objekt** sagt, wofür ein Vertrag da ist, zum Beispiel „Auto“ für Versicherung, Leasing und Schutzbrief. Du trägst es beim Vertrag ein und
filterst danach unter **Verträge**. Objekte aus privaten Verträgen sehen andere nicht.

**Icons** gibst du einem Vertrag beim Bearbeiten, zum Beispiel das Logo des Anbieters. Ein Icon lässt sich bei beliebig vielen Verträgen
verwenden. Anlegen, ändern und löschen kannst du sie unter **Verträge → drei Punkte → Icons verwalten**. Sie gelten für den ganzen Haushalt
und sind in den Sicherungen enthalten.

**Private Verträge** sieht in der Anwendung nur die Person, die sie angelegt hat. Wer den Server betreibt, kann technisch
trotzdem auf die Datenbank zugreifen.

## Paperless-ngx anbinden

Getestet mit Paperless-ngx 3.6.3. Die Anwendung legt dort neue Dokumente ab, vorhandene ändert und löscht sie nicht.

1. Ein Verwalter trägt unter **Einstellungen → Verwaltung → Paperless-Anbindung** die Adresse ein. Läuft Paperless-ngx auf demselben Server, nimm dessen
   Adresse im Heimnetz, zum Beispiel `http://192.168.1.10:8000`. `localhost` funktioniert nicht, weil die Anwendung in Docker läuft.
   Die Anfragen kommen von deinem Server, nicht aus deinem Browser. Ein Zugriffsschutz vor Paperless-ngx,
   zum Beispiel eine Access List im Nginx Proxy Manager, muss die IP-Adresse des Servers erlauben.
2. Jede Person verbindet unter **Einstellungen → Paperless-Zugang** ihren eigenen Zugang mit dem Schlüssel aus ihrem Paperless-Profil. Er wird verschlüsselt gespeichert.
   Die Anwendung zeigt jeder Person nur, was sie auch in Paperless-ngx sehen darf. Ein Administrator-Konto sieht dort alles.
3. Der Verwalter wählt in der Paperless-Anbindung, an welchen Dokumenttypen oder Schlagwörtern Verträge zu erkennen sind. Solche Dokumente stehen unter
   **Verträge → Aus Paperless**, bis sie zugeordnet oder als „Kein Vertrag“ ausgeblendet sind.

**Hochladen:** Am Vertrag lädst du PDF und Bilder bis 32 MB hoch. Sie gehen direkt an Paperless-ngx und gehören dort dir. Dein Konto
braucht dafür in Paperless-ngx das Recht, Dokumente hinzuzufügen. Bis die Verarbeitung fertig ist, steht das am Vertrag. Regeln in
Paperless-ngx (Arbeitsabläufe) können Dokumente für weitere Personen freigeben, auch solche zu privaten Verträgen. Steht ein
Reverse Proxy davor, muss er Anfragen dieser Größe durchlassen, bei Nginx mit `client_max_body_size 33m;`.

Gespeichert werden nur Nummer, Titel und Datum eines Dokuments, die Datei bleibt in Paperless-ngx. Wer einen Vertrag sieht, kann
auch dessen Dokumente öffnen. **Ein Dokument an einem gemeinsamen Vertrag ist damit für den ganzen Haushalt sichtbar.** Die
Anwendung nutzt dafür den Zugang der Person, die es verknüpft hat. Ist Paperless-ngx nicht erreichbar, laufen Verträge, Fristen und
Erinnerungen weiter.

## Aufbau

Laravel 13 (PHP) mit Vue 3 über Inertia, PostgreSQL 18, Docker Compose. Vier Dienste laufen dauerhaft: `web`, `hintergrund` (E-Mails und
regelmäßige Aufgaben), `sicherung` und `db`. Die Container laufen ohne Sonderrechte mit schreibgeschütztem Dateisystem. Die
Anwendung greift mit einer eingeschränkten Datenbankrolle zu, die keine Tabellen ändern darf.

## Entwicklung

```bash
composer install && npm install && npm run build
docker run -d --name vv-test -e POSTGRES_USER=test -e POSTGRES_PASSWORD=test -e POSTGRES_DB=vertragsverwaltung_test -p 5432:5432 postgres:18-alpine
DB_USERNAME=test DB_PASSWORD=test vendor/bin/phpunit
vendor/bin/pint
```

Der Browser-Test `tests/browser/ablauf.cjs` läuft gegen eine frische Installation, siehe `.github/workflows/pruefung.yml`.

## Lizenz

[AGPL-3.0-or-later](LICENSE). Verwendet unter anderem Laravel, Vue und Inertia (MIT) sowie die Schrift Inter (OFL-1.1).
