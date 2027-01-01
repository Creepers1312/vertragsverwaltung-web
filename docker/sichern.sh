#!/bin/sh
# Tägliche Sicherung der Datenbank. Der Dienst „sicherung“ ruft das Skript alle zehn Minuten auf.
# Gesichert wird einmal am Tag ab 3 Uhr. War der Server aus, holt der nächste Aufruf es nach.
#   sichern.sh         sichern, falls heute noch nötig
#   sichern.sh jetzt   auf jeden Fall sichern
set -eu
umask 077
ordner=/sicherungen
tage=${BACKUP_TAGE:-30}
case "$tage" in '' | *[!0-9]*) echo "BACKUP_TAGE muss eine Zahl sein." >&2; exit 1 ;; esac

if [ "${1:-}" != jetzt ]; then
  [ "$tage" -gt 0 ] || exit 0
  [ "$(date +%H)" -ge 3 ] || exit 0
  [ -z "$(find "$ordner" -maxdepth 1 -name "${PROJEKT}_$(date +%F)_*_taeglich.sql.gz")" ] || exit 0
fi

datei="$ordner/${PROJEKT}_$(date +%F_%H%M%S)_taeglich.sql.gz"
trap 'rm -f "$ordner/.taeglich.sql" "$ordner/.taeglich.sql.gz"' EXIT
pg_dump --no-owner --no-privileges -f "$ordner/.taeglich.sql"
# Nur vollständige Sicherungen bekommen ihren Namen
tail -n 20 "$ordner/.taeglich.sql" | grep -q 'PostgreSQL database dump complete'
gzip "$ordner/.taeglich.sql"
gzip -t "$ordner/.taeglich.sql.gz"
# Sie gehören dem, dem auch der Ordner gehört, damit er sie ohne root zurückspielen kann
chown "$(stat -c %u:%g "$ordner")" "$ordner/.taeglich.sql.gz"
mv "$ordner/.taeglich.sql.gz" "$datei"
psql -q -v ON_ERROR_STOP=1 -c "INSERT INTO sicherungen VALUES (now() AT TIME ZONE 'UTC') ON CONFLICT DO NOTHING; DELETE FROM sicherungen WHERE fertig_am < now() AT TIME ZONE 'UTC' - interval '90 days'"
echo "Gesichert: $(basename "$datei")"

# Erst nach einer gelungenen Sicherung aufräumen, und nur bei den täglichen. Die neuesten bleiben immer.
[ "$tage" -gt 0 ] || exit 0
find "$ordner" -maxdepth 1 -type f -name "${PROJEKT}_*_taeglich.sql.gz" | sort -r | tail -n +"$((tage + 1))" | while read -r alt; do rm -f -- "$alt"; done
