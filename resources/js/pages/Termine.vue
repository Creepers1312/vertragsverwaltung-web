<script setup>
import { Head } from '@inertiajs/vue3';
import Seitenkopf from '../Komponenten/Seitenkopf.vue';
import Vertragsliste from '../Komponenten/Vertragsliste.vue';

defineProps({ monate: Array, warten: Array });
</script>

<template>
    <Head title="Termine" />
    <Seitenkopf titel="Termine" />
    <Vertragsliste v-if="warten.length" titel="Bestätigung steht aus" hilfe="Hake nach, wenn der Anbieter nicht antwortet" :vertraege="warten" />
    <Vertragsliste v-for="m in monate" :key="m.titel" :titel="m.titel" :vertraege="m.vertraege" />
    <section v-if="!monate.length && !warten.length" class="karte">
        <h2>Keine Termine</h2>
        <p class="gedaempft">Hier stehen die letzten Kündigungstage und das Ende gekündigter Verträge, sobald die Angaben dafür eingetragen sind.</p>
    </section>
</template>
