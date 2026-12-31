<script setup>
import { Head } from '@inertiajs/vue3';
import { computed } from 'vue';

const props = defineProps({ code: Number });
const texte = {
    403: ['Kein Zugriff', 'Dafür fehlt dir die Berechtigung.'],
    404: ['Nicht gefunden', 'Diese Seite gibt es nicht.'],
    429: ['Zu viele Versuche', 'Bitte warte eine Minute und versuche es noch einmal.'],
    503: ['Gleich wieder da', 'Die Anwendung wird gerade aktualisiert.'],
};
const text = computed(() => texte[props.code] ?? ['Das hat nicht geklappt', 'Bitte versuche es noch einmal. Bleibt der Fehler, hilft ein Blick in das Protokoll auf dem Server.']);
</script>

<template>
    <Head :title="text[0]" />
    <h1>{{ text[0] }}</h1>
    <p>{{ text[1] }}</p>
    <a href="/" class="knopf">Zur Übersicht</a>
</template>
