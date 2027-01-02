<script setup>
import { Head, Link, usePage } from '@inertiajs/vue3';
import Seitenkopf from '../../Komponenten/Seitenkopf.vue';

const page = usePage();
</script>

<template>
    <Head title="Dokument nicht verfügbar" />
    <Seitenkopf titel="Dokument nicht verfügbar" />
    <!-- Steht hier fest, der Rahmen zeigt es auf dieser Seite nicht zusätzlich als Meldung -->
    <p class="fehler" role="alert">{{ page.props.errors.allgemein }}</p>
    <div class="reihe">
        <Link href="/vertraege" class="knopf">Alle Verträge</Link>
        <Link href="/einstellungen/paperless" class="knopf">Paperless-Zugang prüfen</Link>
    </div>
</template>
