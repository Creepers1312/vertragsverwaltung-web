<script setup>
import { Head, Link } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import Feld from '../../Komponenten/Feld.vue';
import Vertragszeile from '../../Komponenten/Vertragszeile.vue';

const props = defineProps({ vertraege: Array, arten: Array, papierkorb: Number, paperless: Boolean });
const suche = ref('');
const art = ref('');
const sortierung = ref('frist');
const archiv = ref(false);
const imArchiv = computed(() => props.vertraege.filter((v) => v.archiv).length);

const vorhandeneArten = computed(() => props.arten.filter((a) => props.vertraege.some((v) => v.art === a.wert)));
const treffer = computed(() => {
    const worte = suche.value.toLocaleLowerCase('de').split(/\s+/).filter(Boolean);
    const liste = props.vertraege.filter((v) => {
        const text = [v.name, v.anbieter, v.artTitel, v.zustaendig].join(' ').toLocaleLowerCase('de');
        return v.archiv === archiv.value && (!art.value || v.art === art.value) && worte.every((w) => text.includes(w));
    });
    // Nach Frist sortiert kommt die Liste schon vom Server
    if (sortierung.value === 'name') liste.sort((a, b) => a.name.localeCompare(b.name, 'de'));
    if (sortierung.value === 'preis') liste.sort((a, b) => b.monatCent - a.monatCent);
    return liste;
});
</script>

<template>
    <Head title="Verträge" />
    <div class="seitenkopf">
        <h1>Verträge</h1>
        <div class="reihe">
            <Link v-if="paperless" href="/vertraege/dokumente" class="knopf">Aus Paperless</Link>
            <Link href="/vertraege/neu" class="knopf haupt">Neuer Vertrag</Link>
        </div>
    </div>
    <div v-if="vertraege.length" class="filter">
        <Feld v-model="suche" label="Suchen" type="search" placeholder="Name, Anbieter oder Person" autocomplete="off" />
        <Feld v-model="art" label="Vertragsart">
            <option value="">Alle</option>
            <option v-for="a in vorhandeneArten" :key="a.wert" :value="a.wert">{{ a.titel }}</option>
        </Feld>
        <Feld v-if="imArchiv" v-model="archiv" label="Anzeigen">
            <option :value="false">Laufende</option>
            <option :value="true">Archiv ({{ imArchiv }})</option>
        </Feld>
        <Feld v-model="sortierung" label="Sortieren">
            <option value="frist">Nächste Frist zuerst</option>
            <option value="name">Name</option>
            <option value="preis">Höchster Preis zuerst</option>
        </Feld>
    </div>
    <section class="karte liste">
        <Vertragszeile v-for="v in treffer" :key="v.id" :v="v" />
        <p v-if="!treffer.length" class="listenteil gedaempft">{{ vertraege.length ? 'Kein Vertrag passt zu dieser Auswahl.' : 'Noch keine Verträge eingetragen.' }}</p>
    </section>
    <div class="reihe weit">
        <a v-if="vertraege.length" href="/vertraege/tabelle" download>Als Tabelle herunterladen</a>
        <Link v-if="papierkorb" href="/vertraege/papierkorb">Papierkorb ({{ papierkorb }})</Link>
    </div>
</template>
