<script setup>
import { Head, Link, router } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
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
        ['Angelegt', props.vertrag.angelegt],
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
            <div class="reihe"><h2>{{ vertrag.fristtitel }}</h2><Status :v="vertrag" /></div>
            <p>{{ vertrag.folge }}</p>
            <div v-if="vertrag.fristart === 'fehlt'"><Link :href="`${pfad}/bearbeiten`" class="knopf haupt">Angaben ergänzen</Link></div>
            <template v-else-if="!vertrag.geprueft">
                <p class="gedaempft">Vergleiche die Angaben unten mit deinem Vertrag und bestätige sie, wenn alles stimmt.</p>
                <div><button type="button" class="knopf haupt" @click="router.put(`${pfad}/geprueft`, {}, { preserveScroll: true })">Angaben stimmen</button></div>
            </template>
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

        <div v-if="loeschen" class="reihe">
            <button type="button" class="knopf gefahr" @click="router.delete(pfad)">In den Papierkorb legen</button>
            <button type="button" class="knopf" @click="loeschen = false">Abbrechen</button>
        </div>
        <div v-else><button type="button" class="knopf" @click="loeschen = true">Vertrag löschen</button></div>
    </div>
</template>
