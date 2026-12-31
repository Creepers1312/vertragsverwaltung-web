<script setup>
import { Head, Link, router } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import Entscheidung from '../../Komponenten/Entscheidung.vue';
import Status from '../../Komponenten/Status.vue';

const props = defineProps({ vertrag: Object });
const pfad = computed(() => `/vertraege/${props.vertrag.id}`);
const loeschen = ref(false);
const angaben = computed(() =>
    [
        ['Kosten', props.vertrag.preis],
        ['Im Monatsschnitt', props.vertrag.preis?.endsWith('im Monat') ? null : props.vertrag.monat],
        ['Vertragsnummer', props.vertrag.vertragsnummer],
        ['Kundennummer', props.vertrag.kundennummer],
        ['Zuständig', props.vertrag.zustaendig],
        ['Sichtbar für', props.vertrag.privat ? 'Nur dich' : 'Alle im Haushalt'],
    ].filter(([, wert]) => wert),
);
</script>

<template>
    <Head :title="vertrag.name" />
    <div class="schmal">
        <p><Link href="/vertraege">Alle Verträge</Link></p>
        <div class="seitenkopf">
            <div>
                <h1>{{ vertrag.name }}</h1>
                <p class="gedaempft">{{ [vertrag.anbieter, vertrag.artTitel].filter(Boolean).join(' · ') }}</p>
            </div>
            <Link :href="`${pfad}/bearbeiten`" class="knopf">Bearbeiten</Link>
        </div>

        <section class="karte">
            <div class="reihe"><h2>{{ vertrag.titel }}</h2><Status :v="vertrag" /></div>
            <p>{{ vertrag.folge }}</p>
            <Entscheidung :v="vertrag" voll />
            <div v-if="vertrag.pruefen && vertrag.unvollstaendig"><Link :href="`${pfad}/bearbeiten`" class="knopf">Angaben ergänzen</Link></div>
        </section>

        <section v-if="vertrag.pruefen && !vertrag.unvollstaendig" class="karte">
            <h2>Stimmt die Frist?</h2>
            <p class="gedaempft">Vergleiche die Angaben unten mit deinem Vertrag und bestätige sie, wenn alles stimmt.</p>
            <div><button type="button" class="knopf" @click="router.put(`${pfad}/geprueft`, {}, { preserveScroll: true })">Angaben stimmen</button></div>
        </section>

        <section class="karte liste">
            <div class="listenkopf"><h2>So entsteht die Frist</h2></div>
            <div v-for="[titel, wert] in vertrag.berechnung" :key="titel" class="zeile knapp"><div class="gedaempft">{{ titel }}</div><div>{{ wert }}</div></div>
        </section>

        <section class="karte liste">
            <div class="listenkopf"><h2>Angaben</h2></div>
            <div v-for="[titel, wert] in angaben" :key="titel" class="zeile knapp"><div class="gedaempft">{{ titel }}</div><div class="text">{{ wert }}</div></div>
            <div v-if="vertrag.notizen" class="zeile knapp"><div class="gedaempft">Notizen</div><div class="text notiz">{{ vertrag.notizen }}</div></div>
        </section>

        <section class="karte liste">
            <div class="listenkopf"><h2>Verlauf</h2></div>
            <div v-for="e in vertrag.verlauf" :key="e.id" class="zeile knapp"><div class="gedaempft">{{ e.wann }}</div><div class="text">{{ e.text }}</div></div>
        </section>

        <div v-if="loeschen" class="reihe">
            <button type="button" class="knopf gefahr" @click="router.delete(pfad)">In den Papierkorb legen</button>
            <button type="button" class="knopf" @click="loeschen = false">Abbrechen</button>
        </div>
        <div v-else><button type="button" class="knopf" @click="loeschen = true">Vertrag löschen</button></div>
    </div>
</template>
