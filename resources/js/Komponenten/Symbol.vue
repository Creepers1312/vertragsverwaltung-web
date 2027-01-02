<script setup>
defineProps({ name: { type: String, required: true } });
const formen = {
    uebersicht: 'M4 4h7v7H4zM13 4h7v4h-7zM13 11h7v9h-7zM4 14h7v6H4z',
    einstellungen: 'M4 7h10M18 7h2M4 17h2M10 17h10M14 5v4M6 15v4',
    termine: 'M4 6h16v14H4zM4 10h16M8 3v5M16 3v5',
    kosten: 'M4 20h16M7 20v-6M12 20V5M17 20v-9',
    vertraege: 'M8 4h11v13H8zM5 8v12h11M11 8h5M11 12h5',
    versicherung: 'M12 3l7 3v5c0 5-3 8-7 10-4-2-7-5-7-10V6z',
    internet: 'M3 9c6-5 12-5 18 0M6 13c4-3 8-3 12 0M9 17c2-1.5 4-1.5 6 0',
    mobilfunk: 'M7 3h10v18H7zM11 18h2',
    energie: 'M13 3L5 14h6l-1 7 8-11h-6z',
    wohnen: 'M4 11l8-7 8 7v9H4zM10 20v-6h4v6',
    abo: 'M4 5c3-1 6-1 8 1 2-2 5-2 8-1v14c-3-1-6-1-8 1-2-2-5-2-8-1zM12 6v14',
    freizeit: 'M3 10v4M6 7v10M18 7v10M21 10v4M6 12h12',
    finanzen: 'M3 9l9-5 9 5zM5 9v9M10 9v9M14 9v9M19 9v9M3 20h18',
    sonstiges: 'M4 8l8-4 8 4v8l-8 4-8-4zM4 8l8 4 8-4M12 12v8',
    filter: 'M4 5h16l-6 8v6l-4-2v-4z',
    bearbeiten: 'M4 20h4L19 9l-4-4L4 16zM13 7l4 4',
    loeschen: 'M5 7h14M10 7V4h4v3M7 7l1 13h8l1-13M10.500 11v5M13.500 11v5',
    mehr: 'M12 5v.1M12 12v.1M12 19v.1',
    spaeter: 'M12 4a8 8 0 1 0 0 16a8 8 0 0 0 0-16M12 8v4l3 2',
    verschickt: 'M4 11l16-7-6 16-3-7z',
    rueckgaengig: 'M8 6L4 10l4 4M4 10h10a5 5 0 0 1 0 10h-3',
    pruefen: 'M12 4a8 8 0 1 0 0 16a8 8 0 0 0 0-16M8.500 12l2.500 2.500 4.500-5',
    hochladen: 'M12 16V5M7 10l5-5 5 5M5 20h14',
    herunterladen: 'M12 5v11M7 11l5 5 5-5M5 20h14',
    ok: 'M5 12.5l4.5 4.5L19 7.5',
    achtung: 'M12 4l9 16H3zM12 10v4M12 17v.1',
    neu: 'M12 5v14M5 12h14',
    zurueck: 'M15 5l-7 7 7 7',
    weg: 'M7 7l10 10M17 7L7 17',
    bild: 'M4 5h16v14H4zM4 16l5-5 4 4 2-2 5 4M15.500 9v.1',
    vertrag: 'M6 3h8l4 4v14H6zM14 3v4h4M9 12h6M9 16h6',
};
</script>

<template>
    <svg class="symbol" viewBox="0 0 24 24" aria-hidden="true"><path :d="formen[name]" /></svg>
</template>
