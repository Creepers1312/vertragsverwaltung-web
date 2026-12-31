<script setup>
import { Head, Link, usePage } from '@inertiajs/vue3';
import Symbol from '../Komponenten/Symbol.vue';
import Vertragsliste from '../Komponenten/Vertragsliste.vue';

defineProps({ anzahl: Number, kostenMonat: String, kostenJahr: String, entscheiden: Array, kuendigungen: Array, pruefen: Array });
const page = usePage();
</script>

<template>
    <Head title="Übersicht" />
    <div class="seitenkopf">
        <h1>Hallo {{ page.props.ich.name }}</h1>
        <Link v-if="anzahl" href="/vertraege/neu" class="knopf haupt">Neuer Vertrag</Link>
    </div>

    <section v-if="!anzahl" class="karte">
        <span class="symbolfeld"><Symbol name="vertrag" /></span>
        <h2>Noch keine laufenden Verträge</h2>
        <p class="gedaempft">Trage deinen ersten Vertrag ein. Name und Vertragsart genügen für den Anfang, den Rest kannst du später ergänzen.</p>
        <div><Link href="/vertraege/neu" class="knopf haupt">Ersten Vertrag eintragen</Link></div>
    </section>

    <template v-else>
        <div class="kennzahlen">
            <section class="karte"><h2>Laufende Verträge</h2><strong>{{ anzahl }}</strong></section>
            <section class="karte"><h2>Kosten im Monatsschnitt</h2><strong>{{ kostenMonat }}</strong><p class="klein gedaempft">{{ kostenJahr }} im Jahr</p></section>
            <section class="karte"><h2>Offene Entscheidungen</h2><strong>{{ entscheiden.length }}</strong></section>
        </div>

        <Vertragsliste titel="Jetzt entscheiden" hilfe="Verträge mit Kündigungstag in den nächsten 90 Tagen" :vertraege="entscheiden" entscheiden leer="Im Moment ist nichts zu entscheiden." />
        <Vertragsliste v-if="kuendigungen.length" titel="Kündigungen" hilfe="Hier fehlt noch das Verschicken oder die Bestätigung" :vertraege="kuendigungen" entscheiden />
        <Vertragsliste v-if="pruefen.length" titel="Angaben prüfen" hilfe="Hier fehlt etwas oder die berechnete Frist ist noch nicht bestätigt" :vertraege="pruefen" />
    </template>
</template>
