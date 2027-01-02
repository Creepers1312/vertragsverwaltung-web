#!/usr/bin/env bash
# =============================================================================
#  Vertragsverwaltung – Installation und Update mit Docker Compose
#
#  Erstinstallation (noch keine .env vorhanden):
#     git clone https://github.com/Creepers1312/vertragsverwaltung-web.git /opt/vertragsverwaltung
#     cd /opt/vertragsverwaltung && ./deploy.sh
#     -> fragt die wichtigsten Einstellungen ab, legt .env an, erzeugt Passwörter und Schlüssel
#        und zeigt den Link für den ersten Verwalter
#
#  Update (später, im selben Ordner):
#     ./deploy.sh        Sicherung -> git pull -> neu bauen -> starten -> aufräumen
#
#  Weitere Befehle:
#     ./deploy.sh config             Betriebsart, Port, Adresse und Mailserver ändern
#     ./deploy.sh backup [notiz]     Datenbank jetzt sichern
#     ./deploy.sh restore DATEI      Sicherung zurückspielen (fragt nach, sichert vorher)
#     ./deploy.sh zugang E-MAIL      Link für neues Passwort oder offene Einladung anzeigen
#     ./deploy.sh faktor-aus E-MAIL  Zweiten Faktor ausschalten, wenn Gerät und Ersatzcodes weg sind
#     ./deploy.sh mail-test E-MAIL   Testmail über den eingestellten Mailserver senden
#     ./deploy.sh status             Container und Erreichbarkeit
#     ./deploy.sh logs [dienst]      Protokolle verfolgen (web, hintergrund, sicherung, einrichten, db)
#     ./deploy.sh stop               Container stoppen (Daten bleiben erhalten)
#
#  Optionen:
#     -y, --yes       keine Rückfragen (Standardwerte bzw. Umgebungsvariablen)
#     --no-pull       Git-Update überspringen
#     --no-build      Image nicht neu bauen
#     --no-backup     keine Sicherung vor dem Update (nicht empfohlen)
#     -h, --help      diese Hilfe
#
#  Ohne Rückfragen, z. B.:
#     APP_URL=https://vertraege.example.com HAUSHALT="Familie Muster" ADMIN_EMAIL=kim@example.com ./deploy.sh --yes
# =============================================================================
set -Eeuo pipefail
cd "$(dirname "$(readlink -f "$0")")"

# --- Ausgabe -----------------------------------------------------------------
if [ -t 1 ]; then B=$'\e[1m'; G=$'\e[32m'; Y=$'\e[33m'; R=$'\e[31m'; N=$'\e[0m'; else B='' G='' Y='' R='' N=''; fi
step() { echo; echo "${B}==> $*${N}"; }
ok()   { echo "  ${G}✓${N} $*"; }
warn() { echo "  ${Y}!${N} $*"; }
die()  { echo; echo "${R}FEHLER:${N} $*" >&2; exit 1; }

# --- Optionen ----------------------------------------------------------------
ASSUME_YES=false; BUILD=true; GIT_PULL=true; BACKUP=true
COMMAND=''; ARGS=()
while [ $# -gt 0 ]; do
  case "$1" in
    -y|--yes)    ASSUME_YES=true ;;
    --no-pull)   GIT_PULL=false ;;
    --no-build)  BUILD=false ;;
    --no-backup) BACKUP=false ;;
    -h|--help)   sed -n '3,32p' "$0" | sed 's/^# \{0,1\}//'; exit 0 ;;
    -*)          die "Unbekannte Option: $1 (siehe --help)" ;;
    *)           if [ -z "$COMMAND" ]; then COMMAND=$1; else ARGS+=("$1"); fi ;;
  esac
  shift
done
[ "${COMMAND:-update}" = update ] && COMMAND=deploy

# --- Hilfsfunktionen ---------------------------------------------------------
interaktiv() { ! $ASSUME_YES && [ -t 0 ]; }
ask() {  # ask "Frage" "Standard" -> Antwort
  local a
  if ! interaktiv; then echo "$2"; return; fi
  read -r -p "  $1 [$2]: " a </dev/tty
  echo "${a:-$2}"
}
confirm() {  # Standard ja; ohne Terminal und ohne --yes: nein
  $ASSUME_YES && return 0
  [ -t 0 ] || return 1
  local a; read -r -p "  $1 [J/n]: " a </dev/tty
  [[ ! "$a" =~ ^[nN] ]]
}
random() {  # zufällige Zeichenkette A-Za-z0-9
  local s=""
  while [ "${#s}" -lt "$1" ]; do s+=$(head -c 256 /dev/urandom | LC_ALL=C tr -dc 'A-Za-z0-9'); done
  printf '%s' "${s:0:$1}"
}
# .env lesen und schreiben, ohne sie als Shell-Skript auszuführen
env_get() {
  local w; w=$({ grep -E "^$1=" .env 2>/dev/null || true; } | tail -n1 | cut -d= -f2-)
  w=${w#\'}; printf '%s' "${w%\'}"
}
env_set() {  # Werte mit Sonderzeichen in einfachen Anführungszeichen, sonst deutet Compose z. B. $ als Variable
  local w=$2 neu
  [[ "$w" != *"'"* && "$w" != *$'\n'* ]] || die "$1 darf kein ' enthalten."
  [[ "$w" =~ ^[A-Za-z0-9_./:@,+=-]*$ ]] || w="'$w'"
  neu=$(mktemp .env.XXXXXX)
  { grep -vE "^$1=" .env || true; printf '%s=%s\n' "$1" "$w"; } > "$neu"
  chmod 600 "$neu"; mv "$neu" .env
}
vorgabe() { local w="${!1:-}"; [ -n "$w" ] || w=$(env_get "$1"); printf '%s' "${w:-${2:-}}"; }  # Umgebung -> .env -> Standard
primaer_ip() { local ip; ip=$(hostname -I 2>/dev/null | awk '{print $1}') || true; echo "${ip:-localhost}"; }
projektname() { local p; p=$(env_get COMPOSE_PROJECT_NAME); echo "${p:-vertragsverwaltung}"; }

# --- Docker ------------------------------------------------------------------
SUDO=""; DOCKER=(docker)
docker_pruefen() {
  if [ "$(id -u)" -ne 0 ]; then
    command -v sudo >/dev/null && SUDO=sudo
  fi
  if ! command -v docker >/dev/null; then
    warn "Docker ist nicht installiert."
    { [ "$(id -u)" -eq 0 ] || [ -n "$SUDO" ]; } && command -v apt-get >/dev/null \
      || die "Bitte Docker installieren: https://docs.docker.com/engine/install/"
    confirm "Docker jetzt aus den Paketquellen installieren (docker.io, docker-compose-v2)?" || die "Ohne Docker geht es nicht."
    $SUDO apt-get update -qq && $SUDO apt-get install -y -qq docker.io docker-compose-v2
    $SUDO systemctl enable --now docker 2>/dev/null || true
  fi
  if ! docker info >/dev/null 2>&1; then
    { [ -n "$SUDO" ] && sudo docker info >/dev/null 2>&1; } || die "Der Docker-Dienst läuft nicht oder ist für dich nicht freigegeben."
    DOCKER=(sudo docker)
  fi
  "${DOCKER[@]}" compose version >/dev/null 2>&1 || die "Docker Compose v2 fehlt (Paket docker-compose-v2 oder docker-compose-plugin)."
  ok "Docker $("${DOCKER[@]}" version --format '{{.Server.Version}}'), Compose $("${DOCKER[@]}" compose version --short)"
}
compose() { "${DOCKER[@]}" compose "$@"; }
installiert() { [ -f .env ] || die "Keine Installation gefunden (.env fehlt) – zuerst ./deploy.sh"; }
laeuft() { [ -n "$(compose ps -q --status running "$1" 2>/dev/null)" ]; }
artisan() { laeuft web || die "Die Anwendung läuft nicht (./deploy.sh)."; compose exec -T web php artisan "$@"; }
port_belegt() {  # belegt – und nicht von dieser Installation selbst?
  [ -f .env ] && compose ps --format '{{.Ports}}' 2>/dev/null | grep -q ":$1->" && return 1
  (exec 3<>"/dev/tcp/127.0.0.1/$1") 2>/dev/null
}
proxy_netz_erkennen() {  # Docker-Netz eines laufenden Reverse Proxys (Nginx Proxy Manager, Traefik, Caddy …)
  local c
  c=$("${DOCKER[@]}" ps --format '{{.Names}} {{.Image}}' | awk 'tolower($2) ~ /nginx-proxy|traefik|caddy/ {print $1; exit}') || true
  [ -n "$c" ] || return 0
  "${DOCKER[@]}" inspect "$c" --format '{{range $k, $v := .NetworkSettings.Networks}}{{println $k}}{{end}}' \
    | grep -vxE 'bridge|host|none|' | head -n1 || true
}

# --- Einstellungen abfragen --------------------------------------------------
fragen() {
  local erkannt modus netz="" port bind=0.0.0.0 vertraut url host mailport from user pw
  erkannt=$(proxy_netz_erkennen)
  [ -z "$erkannt" ] || ok "Reverse Proxy in Docker gefunden (Netz ${B}$erkannt${N})"
  echo "  Betriebsart:  port  = eigener Port (ohne Proxy, oder Proxy auf einem anderen Rechner)"
  echo "                proxy = im Docker-Netz eines Reverse Proxys auf diesem Server"
  modus=${DEPLOY_MODE:-$(env_get DEPLOY_MODE)}
  $ERSTMALS && [ -z "${DEPLOY_MODE:-}" ] && [ -n "$erkannt" ] && modus=proxy
  modus=$(ask "Betriebsart (port/proxy)" "${modus:-port}")
  [[ "$modus" =~ ^(port|proxy)$ ]] || die "Betriebsart: port oder proxy"

  if [ "$modus" = proxy ]; then
    netz=$(ask "Docker-Netz des Reverse Proxys" "$(vorgabe PROXY_NETWORK "$erkannt")")
    vertraut=$("${DOCKER[@]}" network inspect "$netz" --format '{{range .IPAM.Config}}{{.Subnet}},{{end}}' 2>/dev/null) \
      || die "Das Docker-Netz '$netz' gibt es nicht (docker network ls)."
    vertraut=${vertraut%,}
    bind=127.0.0.1
  fi
  port=$(ask "Port der Anwendung$([ "$modus" = port ] || echo " (nur lokal, für Prüfungen)")" "$(vorgabe WEB_PORT 8090)")
  while :; do
    [[ "$port" =~ ^[0-9]{1,5}$ ]] && [ "$port" -ge 1 ] && [ "$port" -le 65535 ] || die "Port: Zahl von 1 bis 65535"
    port_belegt "$port" || break
    warn "Port $port ist schon belegt."
    port=$(ask "Anderen Port wählen" "$((port + 1))")
  done

  url=$(vorgabe APP_URL)
  if [ -z "${APP_URL:-}" ] && $ERSTMALS; then url="http://$(primaer_ip):$port"; fi
  url=$(ask "Adresse im Browser" "$url"); url=${url%/}
  [[ "$url" =~ ^https?://[^/[:space:]\']+$ ]] || die "Adresse: http(s)://name[:port], ohne Pfad"
  [[ "$url" == https://* ]] || warn "Ohne https:// werden Passwörter unverschlüsselt übertragen – nur für Tests im eigenen Netz."
  if [ "$modus" = port ]; then
    vertraut=$(vorgabe TRUSTED_PROXIES); [ "$(env_get DEPLOY_MODE)" = proxy ] && vertraut=${TRUSTED_PROXIES:-}
    vertraut=$(ask "IP des Reverse Proxys auf einem anderen Rechner (leer = keiner)" "$vertraut")
  fi
  [[ "$vertraut" =~ ^[0-9a-fA-F:./,]*$ ]] || die "IP des Proxys: nur Adressen oder Netze, mit Komma getrennt"

  host=$(ask "Mailserver (leer = später in der Anwendung, - = entfernen)" "$(vorgabe MAIL_HOST)")
  [ "$host" != - ] || host=""
  if [ -n "$host" ]; then
    mailport=$(ask "Port des Mailservers" "$(vorgabe MAIL_PORT 587)")
    from=$(vorgabe MAIL_FROM_ADDRESS); $ERSTMALS && from=${MAIL_FROM_ADDRESS:-${MAIL_USERNAME:-$from}}
    user=$(ask "Benutzer am Mailserver (leer = ohne Anmeldung)" "$(vorgabe MAIL_USERNAME)")
    [[ "$user" != *@* ]] || ! $ERSTMALS || from=$user
    from=$(ask "Absenderadresse" "$from")
    [[ "$from" == ?*@?*.?* ]] || die "Absenderadresse ungültig: $from"
    pw=$(vorgabe MAIL_PASSWORD)
    if [ -n "$user" ] && interaktiv; then
      local neu; read -r -s -p "  Passwort für $user (wird nicht angezeigt$([ -z "$pw" ] || echo ", leer = unverändert")): " neu </dev/tty; echo
      pw=${neu:-$pw}
    fi
    env_set MAIL_PORT "$mailport"; env_set MAIL_USERNAME "$user"; env_set MAIL_PASSWORD "$pw"; env_set MAIL_FROM_ADDRESS "$from"
  fi
  env_set MAIL_HOST "$host"
  env_set DEPLOY_MODE "$modus"; env_set PROXY_NETWORK "$netz"; env_set WEB_PORT "$port"; env_set WEB_BIND "$bind"
  env_set TRUSTED_PROXIES "$vertraut"; env_set APP_URL "$url"
  # COMPOSE_FILE ergibt sich aus der Betriebsart
  env_set COMPOSE_FILE "docker-compose.yml$([ "$modus" = port ] || echo ":deploy/compose.proxy.yml")"
}

erstinstallation() {
  step "Erstinstallation – Einstellungen"
  echo "  Enter übernimmt den Wert in [Klammern]. Alles lässt sich später mit ./deploy.sh config ändern."
  local projekt
  HAUSHALT=$(ask "Name des Haushalts" "${HAUSHALT:-Unser Haushalt}")
  ADMIN_EMAIL=$(ask "Deine E-Mail-Adresse (erster Verwalter)" "${ADMIN_EMAIL:-}")
  [[ "$ADMIN_EMAIL" == ?*@?*.?* ]] || die "Bitte eine gültige E-Mail-Adresse angeben (ohne Rückfragen: ADMIN_EMAIL=…)."
  projekt=${COMPOSE_PROJECT_NAME:-vertragsverwaltung}
  [[ "$projekt" =~ ^[a-z0-9][a-z0-9_-]*$ ]] || die "COMPOSE_PROJECT_NAME: nur Kleinbuchstaben, Ziffern, - und _."
  [ -z "$(compose -p "$projekt" ps -aq 2>/dev/null)" ] || die "Es gibt schon ein Compose-Projekt '$projekt'. Mit COMPOSE_PROJECT_NAME=… einen anderen Namen wählen."
  # Neue Passwörter passen nicht zu einer vorhandenen Datenbank
  [ ! -e "${DATEN_DIR:-./daten}/postgres" ] || die "In ${DATEN_DIR:-./daten} liegt schon eine Datenbank, aber die .env fehlt. Bitte die alte .env zurücklegen."

  (umask 077; cp .env.example .env)
  trap 'rm -f .env .env.??????; echo "  (unvollständige .env entfernt – einfach erneut starten)" >&2' EXIT
  env_set COMPOSE_PROJECT_NAME "$projekt"
  [ -z "${DATEN_DIR:-}" ] || env_set DATEN_DIR "$DATEN_DIR"
  [ -z "${BACKUP_DIR:-}" ] || env_set BACKUP_DIR "$BACKUP_DIR"
  fragen
  env_set APP_KEY "base64:$(head -c 32 /dev/urandom | base64 | tr -d '\n')"
  env_set DB_PASSWORD "$(random 32)"
  env_set DB_APP_PASSWORD "$(random 32)"
  trap - EXIT
  ok ".env angelegt (nur für dich lesbar)"
}

env_ergaenzen() {  # Einstellungen, die mit einer neuen Version dazugekommen sind
  local key val
  while IFS='=' read -r key val; do
    [[ "$key" =~ ^[A-Z_][A-Z0-9_]*$ ]] && ! grep -qE "^$key=" .env || continue
    printf '%s=%s\n' "$key" "$val" >> .env
    ok "Neue Einstellung ergänzt: $key"
  done < .env.example
  [ -n "$(env_get APP_KEY)" ] || die "APP_KEY fehlt in der .env. Bitte den bisherigen Schlüssel eintragen."
}

# --- Sicherung ---------------------------------------------------------------
backup_anlegen() {  # backup_anlegen "notiz" -> legt Datei an, gibt Pfad aus
  local dir notiz datei
  dir=$(env_get BACKUP_DIR); dir=${dir:-./backups}
  mkdir -p "$dir" && chmod 700 "$dir" || return 1
  notiz=$(printf '%s' "$1" | tr -cs 'A-Za-z0-9._-' '-' | cut -c1-40)
  # Dieselbe Zeitzone wie der Dienst „sicherung“, sonst stimmt die Reihenfolge nicht
  datei="$dir/$(projektname)_$(TZ=$(vorgabe TZ Europe/Berlin) date +%F_%H%M%S)_$notiz.sql.gz"
  compose up -d --wait db >/dev/null 2>&1 || return 1
  # Rollen und Rechte legt „einrichten“ wieder an. awk schlägt fehl, wenn die Sicherung nicht vollständig ist.
  if ( set -o pipefail; umask 077
       compose exec -T db sh -c 'pg_dump -U "$POSTGRES_USER" -d "$POSTGRES_DB" --no-owner --no-privileges --exclude-table-data=sicherungsauftraege --exclude-table-data=sicherungsdateien' \
         | awk '{ print } /PostgreSQL database dump complete/ { ok = 1 } END { exit ok ? 0 : 3 }' | gzip > "$datei" ); then
    echo "$datei"
  else
    rm -f "$datei"; return 1
  fi
}
backups_aufraeumen() {  # nur die automatischen Sicherungen vor Updates begrenzen
  local dir keep; dir=$(env_get BACKUP_DIR); keep=$(env_get BACKUP_KEEP)
  { find "${dir:-./backups}" -maxdepth 1 -type f -name "$(projektname)_*_vor-Update.sql.gz" 2>/dev/null || true; } \
    | sort -r | tail -n +"$((${keep:-14} + 1))" | while read -r f; do rm -f -- "$f"; done
}
restore() {
  local datei="${ARGS[0]:-}" a="" vorher
  installiert
  [ -f "$datei" ] || die "Aufruf: ./deploy.sh restore backups/….sql.gz"
  gzip -t "$datei" 2>/dev/null && [[ "$(gzip -dc "$datei" | tail -n 20)" == *"PostgreSQL database dump complete"* ]] \
    || die "$datei ist keine vollständige Sicherung."
  warn "Die aktuelle Datenbank wird durch ${B}$datei${N} ersetzt."
  warn "Verschlüsselte Angaben sind nur mit dem APP_KEY lesbar, der damals in der .env stand."
  if $ASSUME_YES; then a=JA; elif [ -t 0 ]; then read -r -p "  Zum Bestätigen JA eingeben: " a </dev/tty; fi
  [ "$a" = JA ] || die "Abgebrochen."
  vorher=$(backup_anlegen vor-Wiederherstellung) || die "Der aktuelle Stand ließ sich nicht sichern – abgebrochen."
  ok "Aktueller Stand gesichert: $vorher"
  compose stop -t 5 web hintergrund sicherung >/dev/null 2>&1
  # In einer Transaktion: schlägt etwas fehl, bleibt der bisherige Stand
  if ! { echo 'SET client_min_messages = warning; DROP SCHEMA public CASCADE; CREATE SCHEMA public;'; gzip -dc "$datei"; } \
      | compose exec -T db sh -c 'psql -q -1 -v ON_ERROR_STOP=1 -U "$POSTGRES_USER" -d "$POSTGRES_DB"' >/dev/null; then
    compose start web hintergrund sicherung >/dev/null 2>&1 || true
    die "Zurückspielen fehlgeschlagen, der bisherige Stand ist unverändert."
  fi
  BUILD=false; starten
  ok "Wiederhergestellt"
}

# --- Update und Start --------------------------------------------------------
git_update() {
  $GIT_PULL || return 0
  { [ -e .git ] && command -v git >/dev/null; } || { warn "Kein Git-Ordner – Code-Update übersprungen."; return 0; }
  [ -z "$(git status --porcelain --untracked-files=no)" ] || { warn "Lokale Änderungen im Ordner – Code-Update übersprungen (git status)."; return 0; }
  git rev-parse '@{u}' >/dev/null 2>&1 || { warn "Kein Upstream-Branch – Code-Update übersprungen."; return 0; }
  local vorher nachher skript
  vorher=$(git rev-parse --short HEAD); skript=$(git hash-object deploy.sh)
  git pull --ff-only --quiet || die "git pull fehlgeschlagen. Es wurde nichts verändert, die Anwendung läuft weiter."
  nachher=$(git rev-parse --short HEAD)
  [ "$vorher" != "$nachher" ] || { ok "Code ist aktuell ($nachher)"; return 0; }
  ok "Code aktualisiert: $vorher -> $nachher"
  if [ "$skript" != "$(git hash-object deploy.sh)" ]; then
    ok "deploy.sh wurde aktualisiert – die neue Version übernimmt"
    local opts=(--no-pull --no-backup)
    $ASSUME_YES && opts+=(--yes); $BUILD || opts+=(--no-build)
    exec bash ./deploy.sh "${opts[@]}"
  fi
}
starten() {
  # Ab hier gilt nur die .env: Umgebungsvariablen waren nur Vorgaben für die Fragen
  local key
  while IFS='=' read -r key _; do [[ "$key" =~ ^[A-Z_][A-Z0-9_]*$ ]] && unset "$key"; done < .env
  compose config -q || die "Die Einstellungen sind ungültig (siehe Meldung oben)."
  if $BUILD; then
    compose build --pull --quiet --build-arg PAKETSTAND="$(date +%F)" || die "Bauen fehlgeschlagen. Die bisherige Version läuft weiter."; ok "Image gebaut"
    # Kleine Updates der Datenbank innerhalb derselben Hauptversion
    compose pull --quiet db 2>/dev/null || warn "Das Datenbank-Image ließ sich nicht aktualisieren, es bleibt beim vorhandenen."
  fi
  mkdir -p "$(vorgabe DATEN_DIR ./daten)/postgres"
  chmod 700 "$(vorgabe DATEN_DIR ./daten)" 2>/dev/null || true
  local sicherungen; sicherungen=$(vorgabe BACKUP_DIR ./backups)
  mkdir -p "$sicherungen" && chmod 700 "$sicherungen" || die "Der Ordner für Sicherungen lässt sich nicht anlegen: $sicherungen"
  # Migrationen immer ausführen, auch wenn sich am Dienst selbst nichts geändert hat
  compose up -d --wait db >/dev/null 2>&1 || { compose logs --tail 30 db; die "Die Datenbank startet nicht."; }
  compose run --rm -T einrichten >/tmp/vv-einrichten.$$ 2>&1 || { cat /tmp/vv-einrichten.$$; rm -f /tmp/vv-einrichten.$$; die "Die Datenbank ließ sich nicht einrichten."; }
  rm -f /tmp/vv-einrichten.$$
  compose up -d --remove-orphans --wait web hintergrund sicherung 2>/dev/null || { compose ps -a; compose logs --tail 30 web; die "Nicht alle Dienste laufen (./deploy.sh logs)."; }
  ok "Anwendung läuft"
}
hinweise() {
  echo "  Adresse:      ${B}$(env_get APP_URL)${N}"
  if [ "$(env_get DEPLOY_MODE)" = proxy ]; then echo "  Reverse Proxy: Ziel http://$(projektname)-web:8080"
  else echo "  Reverse Proxy: Ziel http://$(primaer_ip):$(env_get WEB_PORT) (falls vorhanden)"; fi
  [ -n "$(env_get MAIL_HOST)" ] || echo "  E-Mails:      einstellen in der Anwendung unter Einstellungen → Benachrichtigungen"
  echo "  Update:       ./deploy.sh"
}
deploy() {
  step "Voraussetzungen prüfen"; docker_pruefen
  if [ -f .env ]; then
    step "Bestehende Installation – Update"
    if $BACKUP && [ -n "$(compose ps -aq db 2>/dev/null)" ]; then
      local f; f=$(backup_anlegen vor-Update) || die "Sicherung fehlgeschlagen – Update abgebrochen (./deploy.sh logs db)."
      ok "Datenbank gesichert: $f"
    fi
    git_update; env_ergaenzen
  else
    ERSTMALS=true; erstinstallation
  fi
  step "Bauen und starten"
  local haushalt=${HAUSHALT:-} email=${ADMIN_EMAIL:-} link=""
  starten
  $ERSTMALS && { link=$(artisan app:einrichten "$haushalt" "$email") || die "Der Haushalt ließ sich nicht anlegen: $link"; }
  backups_aufraeumen
  "${DOCKER[@]}" image prune -f >/dev/null 2>&1 || true
  step "Fertig"; hinweise
  if [ -n "$link" ]; then
    echo; echo "  Jetzt im Browser öffnen, um deinen Zugang einzurichten (gilt 7 Tage):"
    echo "  ${B}$link${N}"
    echo; echo "  ${Y}Wichtig:${N} Bewahre eine Kopie der Datei .env getrennt von den Sicherungen auf, zum Beispiel im Passwort-Manager."
  fi
}

ERSTMALS=false
main() {
  case "$COMMAND" in
    deploy)    deploy ;;
    config)    docker_pruefen; installiert; step "Einstellungen ändern"; fragen; BUILD=false; step "Neu starten"; starten; hinweise ;;
    backup)    docker_pruefen; installiert
               f=$(backup_anlegen "${ARGS[*]:-manuell}") || die "Sicherung fehlgeschlagen (./deploy.sh logs db)."
               ok "Gesichert: $f ($(du -h "$f" | cut -f1))" ;;
    restore)   docker_pruefen; restore ;;
    zugang)    docker_pruefen; installiert; artisan app:zugang "${ARGS[0]:?E-Mail-Adresse fehlt}" ;;
    faktor-aus) docker_pruefen; installiert; artisan app:faktor-aus "${ARGS[0]:?E-Mail-Adresse fehlt}" ;;
    mail-test) docker_pruefen; installiert; artisan app:mail-test "${ARGS[0]:?E-Mail-Adresse fehlt}" ;;
    status)    docker_pruefen; installiert; compose ps -a
               if artisan --version >/dev/null 2>&1 && compose exec -T web curl -fsS -o /dev/null http://127.0.0.1:8080/up; then ok "Anwendung antwortet"; else die "Anwendung antwortet nicht"; fi ;;
    logs)      docker_pruefen; installiert; compose logs -f --tail 100 "${ARGS[@]}" ;;
    stop)      docker_pruefen; installiert; compose stop; ok "Gestoppt – Daten bleiben erhalten (Start: ./deploy.sh)" ;;
    *)         die "Unbekannter Befehl: $COMMAND (siehe --help)" ;;
  esac
}
# In einer Zeile: bash liest nicht weiter, falls git pull das Skript während des Laufs ersetzt
{ main; exit $?; }
