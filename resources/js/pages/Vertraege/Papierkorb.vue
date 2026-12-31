<script setup>
import { Head, Link, router } from '@inertiajs/vue3';
import { ref } from 'vue';

defineProps({ vertraege: Array });
const endgueltig = ref(null);
const loeschen = (id) => router.delete(`/vertraege/${id}/endgueltig`, { preserveScroll: true, onFinish: () => (endgueltig.value = null) });
</script>

<template>
    <Head title="Papierkorb" />
    <div class="schmal">
        <p><Link href="/vertraege">Alle Verträge</Link></p>
        <h1>Papierkorb</h1>
        <section class="karte liste">
            <div v-for="v in vertraege" :key="v.id" class="person">
                <div class="wer">
                    <div>{{ v.name }}</div>
                    <div class="klein gedaempft">{{ v.anbieter ?? v.art }}, gelöscht am {{ v.geloescht }}</div>
                </div>
                <div v-if="endgueltig === v.id" class="reihe">
                    <button type="button" class="knopf gefahr" @click="loeschen(v.id)">Endgültig löschen</button>
                    <button type="button" class="knopf" @click="endgueltig = null">Abbrechen</button>
                </div>
                <div v-else class="reihe">
                    <button type="button" class="knopf" :aria-label="`${v.name} wiederherstellen`" @click="router.put(`/vertraege/${v.id}/wiederherstellen`)">Wiederherstellen</button>
                    <button type="button" class="knopf" :aria-label="`${v.name} löschen`" @click="endgueltig = v.id">Löschen</button>
                </div>
            </div>
            <p v-if="!vertraege.length" class="listenteil gedaempft">Der Papierkorb ist leer.</p>
        </section>
    </div>
</template>
