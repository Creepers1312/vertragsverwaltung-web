<script setup>
import { Head, router } from '@inertiajs/vue3';
import { ref } from 'vue';
import Blatt from '../../Komponenten/Blatt.vue';
import Rueckfrage from '../../Komponenten/Rueckfrage.vue';
import Seitenkopf from '../../Komponenten/Seitenkopf.vue';
import Symbol from '../../Komponenten/Symbol.vue';
import Symbolknopf from '../../Komponenten/Symbolknopf.vue';

defineProps({ vertraege: Array });
const gewaehlt = ref(null);
const oeffnen = (v, was) => (gewaehlt.value = { ...v, was });
const loeschen = (id) => router.delete(`/vertraege/${id}/endgueltig`, { preserveScroll: true, onFinish: () => (gewaehlt.value = null) });
</script>

<template>
    <Head title="Papierkorb" />
    <div class="schmal">
        <Seitenkopf titel="Papierkorb" zurueck="/vertraege" zurueck-text="Alle Verträge" />
        <section class="karte liste">
            <div v-for="v in vertraege" :key="v.id" class="person">
                <div class="wer">
                    <div>{{ v.name }}</div>
                    <div class="klein gedaempft">{{ v.anbieter ?? v.art }}, gelöscht am {{ v.geloescht }}</div>
                </div>
                <div class="symbole">
                    <Symbolknopf name="loeschen" :label="`${v.name} endgültig löschen`" aria-haspopup="dialog" @click="oeffnen(v, 'loeschen')" />
                    <Symbolknopf name="mehr" :label="`${v.name}: weitere Funktionen`" aria-haspopup="dialog" @click="oeffnen(v, 'mehr')" />
                </div>
            </div>
            <p v-if="!vertraege.length" class="listenteil gedaempft">Der Papierkorb ist leer.</p>
        </section>
        <Blatt v-if="gewaehlt?.was === 'mehr'" :titel="gewaehlt.name" @schliessen="gewaehlt = null">
            <div class="funktionen"><button type="button" @click="router.put(`/vertraege/${gewaehlt.id}/wiederherstellen`)"><Symbol name="rueckgaengig" />Wiederherstellen</button></div>
        </Blatt>
        <Rueckfrage v-if="gewaehlt?.was === 'loeschen'" titel="Endgültig löschen?" knopf="Endgültig löschen" @ja="loeschen(gewaehlt.id)" @schliessen="gewaehlt = null">„{{ gewaehlt.name }}“ lässt sich danach nicht wiederherstellen.</Rueckfrage>
    </div>
</template>
