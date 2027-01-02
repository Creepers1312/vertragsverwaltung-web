<script>
// Beim Zurückgehen im Browser liefert der Verlauf alte Meldungen noch einmal
const gezeigt = new Set();
</script>

<script setup>
import { router, usePage } from '@inertiajs/vue3';
import { onUnmounted, ref, watch } from 'vue';
import Symbol from './Symbol.vue';

// Bestätigungen verschwinden von selbst, Fehler bleiben, bis man sie schließt oder es erneut versucht
const DAUER = 7000;
const page = usePage();
const meldung = ref(null);
const fehler = ref(null);
let uhr;
const anhalten = () => clearTimeout(uhr);
const weiter = () => {
    anhalten();
    uhr = setTimeout(() => (meldung.value = null), DAUER);
};

watch(
    () => page.props.meldungNr,
    (nr) => {
        if (!nr || gezeigt.has(nr)) return;
        gezeigt.add(nr);
        meldung.value = page.props.meldung;
        weiter();
    },
    { immediate: true },
);
watch(
    [() => page.url, () => page.props.errors],
    ([url, errors], [alteUrl]) => {
        if (errors?.allgemein && page.component !== 'Vertraege/Dokumentfehler') {
            fehler.value = errors.allgemein;
            meldung.value = null;
        } else if (url !== alteUrl) fehler.value = null;
    },
    { immediate: true },
);
const abmelden = router.on('start', ({ detail }) => detail.visit.method !== 'get' && (fehler.value = null));
onUnmounted(() => {
    anhalten();
    abmelden();
});
</script>

<template>
    <div class="meldungen">
        <div role="status">
            <div v-if="meldung" class="meldung" @mouseenter="anhalten" @mouseleave="weiter" @focusin="anhalten" @focusout="weiter">
                <Symbol name="ok" /><p>{{ meldung }}</p>
                <button type="button" class="schliessen" aria-label="Meldung schließen" @click="meldung = null"><Symbol name="weg" /></button>
            </div>
        </div>
        <div role="alert">
            <div v-if="fehler" class="meldung fehlschlag">
                <Symbol name="achtung" /><p>{{ fehler }}</p>
                <button type="button" class="schliessen" aria-label="Meldung schließen" @click="fehler = null"><Symbol name="weg" /></button>
            </div>
        </div>
    </div>
</template>
