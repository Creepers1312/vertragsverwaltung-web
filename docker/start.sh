#!/bin/bash
# Startet je nach Dienst die Webanwendung, den Hintergrunddienst oder die Datenbankeinrichtung
set -euo pipefail
mkdir -p /tmp/apache2 /tmp/ansichten

case "${1:-web}" in
  web)
    exec apache2-foreground ;;
  hintergrund)
    # Endet einer der beiden Prozesse, endet der Container und Docker startet ihn neu
    php artisan queue:work --sleep=3 --max-time=3600 &
    php artisan schedule:work --quiet &
    trap 'kill $(jobs -p) 2>/dev/null; wait; exit 0' TERM INT
    wait -n
    exit 1 ;;
  einrichten)
    php artisan migrate --force
    php artisan app:datenbankrolle ;;
  *)
    exec "$@" ;;
esac
