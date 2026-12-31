# Vertragsverwaltung

Quelloffene, selbst gehostete Vertragsverwaltung für Haushalte. Sie soll rechtzeitig zeigen, welche Verträge eine
Entscheidung brauchen und was passiert, wenn niemand handelt. Paperless-ngx lässt sich später anbinden, ist aber nicht nötig.

> **Stand:** Verträge lassen sich erfassen, auch privat, die Anwendung berechnet den letzten Kündigungstag und
> begleitet Kündigungen bis zur Bestätigung und erinnert per E-Mail. Paperless-ngx folgt.

## Installation

Voraussetzung ist ein Linux-Server mit Git. Docker installiert das Skript auf Debian und Ubuntu auf Wunsch mit.

```bash
git clone https://github.com/Creepers1312/vertragsverwaltung-web.git /opt/vertragsverwaltung
cd /opt/vertragsverwaltung
./deploy.sh
```

Das Skript fragt Name des Haushalts, E-Mail-Adresse, Port, Adresse und Mailserver ab. Am Ende zeigt es einen Link, über den
du deinen Zugang einrichtest. Weitere Personen lädst du danach unter **Einstellungen** ein.

**Bewahre eine Kopie der Datei `.env` getrennt von den Sicherungen auf.** Sie enthält den Schlüssel `APP_KEY`, ohne den
verschlüsselte Angaben nicht mehr lesbar sind.

## Betrieb

| Befehl | Wirkung |
| --- | --- |
| `./deploy.sh` | Update: Sicherung, neuer Code, neu bauen, Datenbank anpassen, starten |
| `./deploy.sh config` | Port, Adresse, Reverse Proxy und Mailserver ändern |
| `./deploy.sh backup` | Datenbank jetzt sichern (Ordner `backups`) |
| `./deploy.sh restore DATEI` | Sicherung zurückspielen, der aktuelle Stand wird vorher gesichert |
| `./deploy.sh zugang E-MAIL` | Link für ein neues Passwort anzeigen, wenn keine E-Mail ankommt |
| `./deploy.sh mail-test E-MAIL` | Mailversand prüfen |
| `./deploy.sh status`, `logs`, `stop` | Zustand, Protokolle, Anhalten |

Vor jedem Update entsteht automatisch eine Sicherung. Eine tägliche Sicherung in der Anwendung folgt. Bis dahin genügt ein Eintrag
in `/etc/cron.d/vertragsverwaltung`:

```
30 3 * * * root /opt/vertragsverwaltung/deploy.sh backup taeglich
```

Tägliche Sicherungen löscht das Skript nicht von selbst.

**Reverse Proxy:** Für den Alltag gehört HTTPS davor. Läuft der Proxy (zum Beispiel Nginx Proxy Manager oder Traefik) auf demselben
Server in Docker, wähle die Betriebsart `proxy`. Ziel ist dann `http://vertragsverwaltung-web:8080`. Läuft er auf einem anderen
Rechner, wähle `port` und gib dessen IP-Adresse an.

## So rechnet die Anwendung

Aus Beginn, Mindestlaufzeit, Verlängerung und Kündigungsfrist entsteht der letzte Tag, an dem die Kündigung beim Anbieter sein
muss. Beispiel: Beginn 01.04.2019, 12 Monate, Verlängerung um 12 Monate, Frist 3 Monate. Die Laufzeit endet am 31.03., die
Kündigung muss am 31.12. da sein. Fällt ein Monatsende auf einen kürzeren Monat, gilt der frühere, sichere Tag. Die Berechnung
ist eine Hilfe und keine Rechtsberatung, maßgeblich ist der Vertrag. Sonderkündigungsrechte berücksichtigt sie nicht.

**Entscheidungen** stehen ab 90 Tagen vor dem Kündigungstag in der Übersicht. „Behalten“ gilt bis zum nächsten Kündigungstag,
„Später“ fragt nach einer Woche wieder, spätestens am Tag vor der Frist. Die Anwendung verschickt keine Kündigungen, sie hält
fest, wann du sie verschickt hast und ob der Anbieter sie bestätigt hat.

**Erinnerungen** kommen einmal am Tag ab 7 Uhr als eine gesammelte E-Mail, voreingestellt 60, 30, 7 und 1 Tag vor einer Frist.
Jede Person ändert das unter **Einstellungen**. Fehlt nach einer verschickten Kündigung die Bestätigung, erinnert die Anwendung
alle zwei Wochen. War der Server aus, holt sie die Prüfung nach. Nötig ist ein Mailserver (`./deploy.sh config`, danach
`./deploy.sh mail-test E-MAIL`).

**Private Verträge** sieht in der Anwendung nur die Person, die sie angelegt hat. Wer den Server betreibt, kann technisch
trotzdem auf die Datenbank zugreifen.

## Aufbau

Laravel 13 (PHP) mit Vue 3 über Inertia, PostgreSQL 18, Docker Compose. Drei Dienste laufen dauerhaft: `web`, `hintergrund` (E-Mails und
regelmäßige Aufgaben) und `db`. Die Container laufen ohne Sonderrechte mit schreibgeschütztem Dateisystem. Die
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
