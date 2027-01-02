<script setup>
import { Head } from '@inertiajs/vue3';
import { computed } from 'vue';
import { t } from '../sprache';

const props = defineProps({ code: Number });
const texte = {
    403: [t('Kein Zugriff'), t('Dafür fehlt dir die Berechtigung.')],
    404: [t('Nicht gefunden'), t('Diese Seite gibt es nicht.')],
    429: [t('Zu viele Versuche'), t('Bitte warte eine Minute und versuche es noch einmal.')],
    503: [t('Gleich wieder da'), t('Die Anwendung wird gerade aktualisiert.')],
};
const text = computed(() => texte[props.code] ?? [t('Das hat nicht geklappt'), t('Bitte versuche es noch einmal. Bleibt der Fehler, hilft ein Blick in das Protokoll auf dem Server.')]);
</script>

<template>
    <Head :title="text[0]" />
    <h1>{{ text[0] }}</h1>
    <p>{{ text[1] }}</p>
    <a href="/" class="knopf">{{ $t('Zur Übersicht') }}</a>
</template>
