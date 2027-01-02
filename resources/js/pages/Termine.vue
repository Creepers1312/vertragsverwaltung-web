<script setup>
import { Head } from '@inertiajs/vue3';
import Seitenkopf from '../Komponenten/Seitenkopf.vue';
import Vertragsliste from '../Komponenten/Vertragsliste.vue';

defineProps({ monate: Array, warten: Array });
</script>

<template>
    <Head :title="$t('Termine')" />
    <Seitenkopf :titel="$t('Termine')" />
    <Vertragsliste v-if="warten.length" :titel="$t('Bestätigung steht aus')" :hilfe="$t('Hake nach, wenn der Anbieter nicht antwortet')" :vertraege="warten" />
    <Vertragsliste v-for="m in monate" :key="m.titel" :titel="m.titel" :vertraege="m.vertraege" />
    <section v-if="!monate.length && !warten.length" class="karte">
        <h2>{{ $t('Keine Termine') }}</h2>
        <p class="gedaempft">{{ $t('Hier stehen die letzten Kündigungstage und das Ende gekündigter Verträge, sobald die Angaben dafür eingetragen sind.') }}</p>
    </section>
</template>
