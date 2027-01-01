<script setup>
import { Head, Link } from '@inertiajs/vue3';
</script>

<template>
    <!-- Den Grund zeigt der Rahmen über dieser Seite -->
    <Head title="Dokument nicht verfügbar" />
    <h1>Dokument nicht verfügbar</h1>
    <div class="reihe">
        <Link href="/vertraege" class="knopf">Alle Verträge</Link>
        <Link href="/einstellungen/paperless" class="knopf">Paperless-Zugang prüfen</Link>
    </div>
</template>
