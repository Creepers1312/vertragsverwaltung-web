<script setup>
import { Head, Link, router, usePoll } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import Entscheidung from '../../Komponenten/Entscheidung.vue';
import Status from '../../Komponenten/Status.vue';

const props = defineProps({ vertrag: Object, rollen: Array, paperless: Boolean });
const pfad = computed(() => `/vertraege/${props.vertrag.id}`);
const loeschen = ref(false);
const zuLoesen = ref(null);
// Solange Paperless ein hochgeladenes Dokument verarbeitet, alle paar Sekunden nachsehen
const { start, stop } = usePoll(4000, { only: ['vertrag'] }, { autoStart: false });
watch(() => props.vertrag.dokumente.some((d) => d.stand === 'wartet'), (wartet) => (wartet ? start() : stop()), { immediate: true });
const behalten = { preserveScroll: true };
const angaben = computed(() =>
    [
        ['Kosten', props.vertrag.preis],
        ['Im Monatsschnitt', props.vertrag.preis?.endsWith('im Monat') ? null : props.vertrag.monat],
        ['Objekt', props.vertrag.objekt],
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

        <section v-if="paperless || vertrag.dokumente.length" class="karte liste">
            <div class="listenkopf">
                <h2>Dokumente</h2>
                <div v-if="paperless" class="reihe">
                    <Link :href="`${pfad}/dokumente`" class="knopf">Aus Paperless</Link>
                    <Link :href="`${pfad}/hochladen`" class="knopf">Hochladen</Link>
                </div>
            </div>
            <div v-for="d in vertrag.dokumente" :key="d.id" class="person">
                <div class="wer">
                    <a v-if="paperless && d.stand === 'bereit'" :href="`${pfad}/dokumente/${d.id}/ansehen`" target="_blank" rel="noopener">{{ d.titel }}</a>
                    <template v-else>{{ d.titel }}</template>
                    <div v-if="d.stand === 'wartet'" class="klein gedaempft" role="status">Paperless verarbeitet das Dokument noch.</div>
                    <div v-else-if="d.stand === 'fehler'" class="fehler">{{ d.fehler ?? 'Paperless hat die Verarbeitung nicht gemeldet. Sieh dort nach.' }}</div>
                    <div v-else-if="d.datum" class="klein gedaempft">{{ d.datum }}</div>
                </div>
                <div v-if="zuLoesen === d.id" class="reihe">
                    <button type="button" class="knopf gefahr" @click="router.delete(`${pfad}/dokumente/${d.id}`, behalten)">{{ d.stand === 'bereit' ? 'Verknüpfung lösen' : 'Eintrag entfernen' }}</button>
                    <button type="button" class="knopf" @click="zuLoesen = null">Abbrechen</button>
                </div>
                <div v-else-if="d.stand !== 'wartet'" class="reihe">
                    <select v-if="d.stand === 'bereit'" class="knopf" :value="d.rolle" :aria-label="`Art von ${d.titel}`" @change="router.put(`${pfad}/dokumente/${d.id}`, { rolle: $event.target.value }, behalten)"><option v-for="r in rollen" :key="r.wert" :value="r.wert">{{ r.titel }}</option></select>
                    <button type="button" class="knopf" :aria-label="`${d.titel} lösen`" @click="zuLoesen = d.id">{{ d.stand === 'bereit' ? 'Lösen' : 'Entfernen' }}</button>
                </div>
            </div>
            <p v-if="!vertrag.dokumente.length" class="listenteil gedaempft">Noch keine Dokumente verknüpft.</p>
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
