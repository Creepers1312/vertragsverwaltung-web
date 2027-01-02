<script setup>
import { Head, Link, usePage } from '@inertiajs/vue3';
import Seitenkopf from '../../Komponenten/Seitenkopf.vue';

const page = usePage();
</script>

<template>
    <Head :title="$t('Dokument nicht verfügbar')" />
    <Seitenkopf :titel="$t('Dokument nicht verfügbar')" />
    <!-- Steht hier fest, der Rahmen zeigt es auf dieser Seite nicht zusätzlich als Meldung -->
    <p class="fehler" role="alert">{{ page.props.errors.allgemein }}</p>
    <div class="reihe">
        <Link href="/vertraege" class="knopf">{{ $t('Alle Verträge') }}</Link>
        <Link href="/einstellungen/paperless" class="knopf">{{ $t('Paperless-Zugang prüfen') }}</Link>
    </div>
</template>
