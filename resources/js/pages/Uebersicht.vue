<script setup>
import { Head, Link, usePage } from '@inertiajs/vue3';
import Symbol from '../Komponenten/Symbol.vue';
import Vertragszeile from '../Komponenten/Vertragszeile.vue';

defineProps({ anzahl: Number, kostenMonat: String, kostenJahr: String, bald: Array, naechster: Object, offen: Array });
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
            <section class="karte">
                <h2>Nächster Kündigungstag</h2>
                <template v-if="naechster"><strong>{{ naechster.name }}</strong><p class="klein gedaempft">{{ naechster.fristtitel }}</p></template>
                <strong v-else>Keiner</strong>
            </section>
        </div>

        <section class="karte liste">
            <div class="listenkopf">
                <div>
                    <h2>In den nächsten 90 Tagen</h2>
                    <p class="klein gedaempft">Letzte Kündigungstage und Verträge, die von selbst enden</p>
                </div>
            </div>
            <Vertragszeile v-for="v in bald" :key="v.id" :v="v" />
            <p v-if="!bald.length" class="listenteil gedaempft">In dieser Zeit steht nichts an.</p>
        </section>

        <section v-if="offen.length" class="karte liste">
            <div class="listenkopf">
                <div>
                    <h2>Angaben prüfen</h2>
                    <p class="klein gedaempft">Hier fehlt etwas oder die berechnete Frist ist noch nicht bestätigt</p>
                </div>
            </div>
            <Vertragszeile v-for="v in offen" :key="v.id" :v="v" />
        </section>
    </template>
</template>
