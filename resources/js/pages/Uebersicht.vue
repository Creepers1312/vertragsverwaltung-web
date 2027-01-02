<script setup>
import { Head, Link, usePage } from '@inertiajs/vue3';
import NeuerVertrag from '../Komponenten/NeuerVertrag.vue';
import Seitenkopf from '../Komponenten/Seitenkopf.vue';
import Symbol from '../Komponenten/Symbol.vue';
import Vertragsliste from '../Komponenten/Vertragsliste.vue';

defineProps({ anzahl: Number, kostenMonat: String, kostenJahr: String, entscheiden: Array, kuendigungen: Array, pruefen: Array, sicherungFehlt: Boolean });
const page = usePage();
</script>

<template>
    <Head title="Übersicht" />
    <Seitenkopf :titel="`Hallo ${page.props.ich.name}`"><NeuerVertrag v-if="anzahl" /></Seitenkopf>

    <p v-if="sicherungFehlt" class="fehler" role="alert">Seit mehr als zwei Tagen gab es keine automatische Sicherung. <Link href="/einstellungen/erweitert">Sicherungen ansehen</Link></p>

    <section v-if="!anzahl" class="karte">
        <span class="symbolfeld"><Symbol name="vertrag" /></span>
        <h2>Noch keine laufenden Verträge</h2>
        <p class="gedaempft">Trage deinen ersten Vertrag ein. Name und Vertragsart genügen für den Anfang, den Rest kannst du später ergänzen.</p>
        <div><Link href="/vertraege/neu" class="knopf haupt">Ersten Vertrag eintragen</Link></div>
    </section>

    <template v-else>
        <div class="kennzahlen">
            <section class="karte"><h2>Laufende Verträge</h2><strong>{{ anzahl }}</strong></section>
            <section class="karte"><h2>Kosten im Monatsschnitt</h2><strong>{{ kostenMonat }}</strong><p class="klein gedaempft"><Link href="/kosten">{{ kostenJahr }} im Jahr</Link></p></section>
            <section class="karte"><h2>Offene Entscheidungen</h2><strong>{{ entscheiden.length }}</strong></section>
        </div>

        <Vertragsliste titel="Jetzt entscheiden" hilfe="Kündigungstag in den nächsten 90 Tagen. Behalten, kündigen oder verschieben kannst du über die drei Punkte." :vertraege="entscheiden" leer="Im Moment ist nichts zu entscheiden." />
        <Vertragsliste v-if="kuendigungen.length" titel="Kündigungen" hilfe="Hier fehlt noch das Verschicken oder die Bestätigung. Trage es über die drei Punkte ein." :vertraege="kuendigungen" />
        <Vertragsliste v-if="pruefen.length" titel="Angaben prüfen" hilfe="Hier fehlt etwas oder die berechnete Frist ist noch nicht bestätigt" :vertraege="pruefen" />
    </template>
</template>
