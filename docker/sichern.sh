#!/bin/sh
# Sicherungen der Datenbank. Der Dienst „sicherung“ ruft das Skript regelmäßig auf.
#   sichern.sh             täglich sichern: einmal am Tag ab 3 Uhr. War der Server aus, holt der nächste Aufruf es nach.
#   sichern.sh jetzt       die tägliche Sicherung auf jeden Fall anlegen
#   sichern.sh auftraege   Aufträge aus der Anwendung ausführen (Einstellungen → Erweitert)
set -eu
umask 077
ordner=/sicherungen
# Nur eigene Dateien, falls mehrere Installationen denselben Ordner nutzen
muster="${PROJEKT:?}_[0-9][0-9][0-9][0-9]-*.sql.gz"

# Werte immer mit -v übergeben und im Befehl als :'name' einsetzen
sql() { psql -XqAt -v ON_ERROR_STOP=1 "$@"; }

melden() {  # melden info|fehler "Text" – derselbe Fehler höchstens alle sechs Stunden
  sql -v stufe="$1" -v text="$2" <<'SQL'
INSERT INTO protokoll (zeitpunkt, stufe, bereich, text, details)
SELECT now() AT TIME ZONE 'UTC', :'stufe', 'sicherung', :'text', CASE WHEN :'stufe' = 'fehler' THEN 'Den Grund zeigt auf dem Server ./deploy.sh logs sicherung.' END
WHERE :'stufe' <> 'fehler' OR NOT EXISTS (
  SELECT 1 FROM protokoll WHERE bereich = 'sicherung' AND text = :'text' AND zeitpunkt > now() AT TIME ZONE 'UTC' - interval '6 hours');
SQL
}

abgleichen() {  # Liste der vorhandenen Dateien für die Anwendung
  {
    echo 'BEGIN; CREATE TEMP TABLE neu (datei text, groesse bigint) ON COMMIT DROP; COPY neu (groesse, datei) FROM STDIN;'
    find "$ordner" -maxdepth 1 -type f -name "$muster" -exec stat -c '%s %n' {} + \
      | sed "s# .*/# #" | grep -E '^[0-9]+ [A-Za-z0-9._-]{1,200}$' | tr ' ' '\t' || true
    printf '%s\n' '\.'
    echo 'DELETE FROM sicherungsdateien WHERE datei NOT IN (SELECT datei FROM neu);'
    echo 'INSERT INTO sicherungsdateien (datei, groesse) SELECT datei, groesse FROM neu ON CONFLICT (datei) DO UPDATE SET groesse = excluded.groesse; COMMIT;'
  } | sql
}

tage_lesen() {  # in der Anwendung eingestellt, sonst aus der .env
  tage=$(sql -c 'SELECT tage FROM sicherungseinstellungen')
  tage=${tage:-${BACKUP_TAGE:-30}}
  case "$tage" in *[!0-9]*) echo "BACKUP_TAGE muss eine Zahl sein." >&2; exit 1 ;; esac
}

sichern() {  # sichern taeglich|manuell
  datei="$ordner/${PROJEKT}_$(date +%F_%H%M%S)_$1.sql.gz"
  neu="$ordner/.sicherung.$$.sql"
  trap 'rm -f "${neu:?}" "${neu:?}.gz"' EXIT
  # Reste eines abgebrochenen Laufs
  find "$ordner" -maxdepth 1 -type f \( -name '.sicherung.*' -o -name '.taeglich.sql*' \) -mmin +720 -delete
  # Offene Aufträge dürfen nach dem Zurückspielen nicht noch einmal laufen, die Dateiliste entsteht neu
  pg_dump --no-owner --no-privileges --exclude-table-data=sicherungsauftraege --exclude-table-data=sicherungsdateien -f "$neu"
  # Nur vollständige Sicherungen bekommen ihren Namen
  tail -n 20 "$neu" | grep -q 'PostgreSQL database dump complete'
  gzip "$neu"
  gzip -t "$neu.gz"
  # Sie gehören dem, dem auch der Ordner gehört, damit er sie ohne root zurückspielen kann
  chown "$(stat -c %u:%g "$ordner")" "$neu.gz"
  mv "$neu.gz" "$datei"
  echo "Gesichert: $(basename "$datei")"
  sql -c "INSERT INTO sicherungen VALUES (now() AT TIME ZONE 'UTC') ON CONFLICT DO NOTHING; DELETE FROM sicherungen WHERE fertig_am < now() AT TIME ZONE 'UTC' - interval '90 days'"
}

taeglich() {
  tage_lesen
  sichern taeglich
  # Erst nach einer gelungenen Sicherung aufräumen, und nur bei den täglichen. Die neuesten bleiben immer.
  [ "$tage" -eq 0 ] || find "$ordner" -maxdepth 1 -type f -name "${muster%.sql.gz}_taeglich.sql.gz" | sort -r | tail -n +"$((tage + 1))" \
    | while read -r alt; do rm -f -- "${alt:?}"; done
  melden info 'Die tägliche Sicherung ist fertig.'
}

loeschen() {  # Der Name kommt aus der Datenbank, deshalb hier noch einmal streng prüfen
  name=${1:?}
  case "$name" in
    *[!A-Za-z0-9._-]*) return 1 ;;
    "${PROJEKT}"_[0-9][0-9][0-9][0-9]-*.sql.gz) ;;
    *) return 1 ;;
  esac
  [ "$name" != "$(find "$ordner" -maxdepth 1 -type f -name "$muster" | sed 's#.*/##' | sort -r | head -n 1)" ] || { echo 'Die neueste Sicherung bleibt erhalten.' >&2; return 1; }
  rm -f -- "${ordner:?}/${name:?}"
  echo "Gelöscht: $name"
}

auftraege() {
  while auftrag=$(sql -F ' ' -c 'SELECT id, art, datei FROM sicherungsauftraege WHERE erledigt_am IS NULL ORDER BY id LIMIT 1') && [ -n "$auftrag" ]; do
    nummer=${auftrag%% *}; rest=${auftrag#* }; art=${rest%% *}; datei=${rest#* }
    fehler=''
    # Als eigener Aufruf, damit ein Fehler darin den Auftrag beendet und nicht diesen Durchlauf
    case "$art" in
      sichern) if sh "$0" von-hand; then melden info 'Die angeforderte Sicherung ist fertig.'; else fehler='Die angeforderte Sicherung ist fehlgeschlagen.'; fi ;;
      loeschen) sh "$0" loeschen "$datei" || fehler='Eine Sicherung ließ sich nicht löschen.' ;;
    esac
    [ -z "$fehler" ] || melden fehler "$fehler"
    abgleichen
    sql -v nummer="$nummer" -v fehler="$fehler" <<'SQL'
UPDATE sicherungsauftraege SET erledigt_am = now() AT TIME ZONE 'UTC', fehler = nullif(:'fehler', '') WHERE id = :'nummer';
DELETE FROM sicherungsauftraege WHERE erledigt_am < now() AT TIME ZONE 'UTC' - interval '30 days';
SQL
  done
}

case "${1:-}" in
  jetzt) taeglich; abgleichen ;;
  von-hand) sichern manuell ;;
  loeschen) loeschen "${2:-}" ;;
  auftraege) auftraege ;;
  '')
    tage_lesen
    if [ "$tage" -gt 0 ] && [ "$(date +%H)" -ge 3 ] && [ -z "$(find "$ordner" -maxdepth 1 -name "${PROJEKT}_$(date +%F)_*_taeglich.sql.gz")" ]; then
      sh "$0" jetzt || { melden fehler 'Die tägliche Sicherung ist fehlgeschlagen.'; exit 1; }
    else
      abgleichen
    fi ;;
  *) echo "Unbekannt: $1" >&2; exit 1 ;;
esac
