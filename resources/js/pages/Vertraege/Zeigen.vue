<script setup>
import { Head, router, usePoll } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import Blatt from '../../Komponenten/Blatt.vue';
import Feld from '../../Komponenten/Feld.vue';
import Rueckfrage from '../../Komponenten/Rueckfrage.vue';
import Seitenkopf from '../../Komponenten/Seitenkopf.vue';
import Status from '../../Komponenten/Status.vue';
import Symbolknopf from '../../Komponenten/Symbolknopf.vue';
import VertragAktionen from '../../Komponenten/VertragAktionen.vue';
import { t } from '../../sprache';

const props = defineProps({ vertrag: Object, rollen: Array, paperless: Boolean });
const pfad = computed(() => `/vertraege/${props.vertrag.id}`);
// Gewähltes Dokument und was damit geschehen soll: „loesen“ oder „art“
const dokument = ref(null);
const rolle = ref('');
const oeffnen = (d, was) => {
    dokument.value = { ...d, was };
    rolle.value = d.rolle;
};
// Solange Paperless ein hochgeladenes Dokument verarbeitet, alle paar Sekunden nachsehen
const { start, stop } = usePoll(4000, { only: ['vertrag'] }, { autoStart: false });
watch(() => props.vertrag.dokumente.some((d) => d.stand === 'wartet'), (wartet) => (wartet ? start() : stop()), { immediate: true });
const behalten = { preserveScroll: true, onFinish: () => (dokument.value = null) };
const angaben = computed(() =>
    [
        [t('Kosten'), props.vertrag.preis],
        [t('Im Monatsschnitt'), props.vertrag.monatlich ? null : props.vertrag.monat],
        [t('Objekt'), props.vertrag.objekt],
        [t('Vertragsnummer'), props.vertrag.vertragsnummer],
        [t('Kundennummer'), props.vertrag.kundennummer],
        [t('Zuständig'), props.vertrag.zustaendig],
        [t('Sichtbar für'), props.vertrag.privat ? t('Nur dich') : t('Alle im Haushalt')],
    ].filter(([, wert]) => wert),
);
</script>

<template>
    <Head :title="vertrag.name" />
    <div class="schmal">
        <Seitenkopf :titel="vertrag.name" :hilfe="[vertrag.anbieter, vertrag.artTitel].filter(Boolean).join(' · ')" zurueck="/vertraege" :zurueck-text="$t('Alle Verträge')" :icon="vertrag.icon ?? undefined">
            <VertragAktionen :v="vertrag" />
        </Seitenkopf>

        <section class="karte">
            <div class="reihe"><h2>{{ vertrag.titel }}</h2><Status :v="vertrag" /></div>
            <p>{{ vertrag.folge }}</p>
            <p v-if="vertrag.pruefen && !vertrag.unvollstaendig" class="gedaempft">{{ $t('Die Frist ist noch ungeprüft. Vergleiche die Angaben unten mit deinem Vertrag und bestätige sie über die drei Punkte.') }}</p>
        </section>

        <section class="karte liste">
            <div class="listenkopf"><h2>{{ $t('So entsteht die Frist') }}</h2></div>
            <div v-for="[titel, wert] in vertrag.berechnung" :key="titel" class="zeile knapp"><div class="gedaempft">{{ titel }}</div><div>{{ wert }}</div></div>
        </section>

        <section class="karte liste">
            <div class="listenkopf"><h2>{{ $t('Angaben') }}</h2></div>
            <div v-for="[titel, wert] in angaben" :key="titel" class="zeile knapp"><div class="gedaempft">{{ titel }}</div><div class="text">{{ wert }}</div></div>
            <div v-if="vertrag.notizen" class="zeile knapp"><div class="gedaempft">{{ $t('Notizen') }}</div><div class="text notiz">{{ vertrag.notizen }}</div></div>
        </section>

        <section v-if="paperless || vertrag.dokumente.length" class="karte liste">
            <div class="listenkopf"><h2>{{ $t('Dokumente') }}</h2></div>
            <div v-for="d in vertrag.dokumente" :key="d.id" class="person">
                <div class="wer">
                    <a v-if="paperless && d.stand === 'bereit'" :href="`${pfad}/dokumente/${d.id}/ansehen`" target="_blank" rel="noopener">{{ d.titel }}</a>
                    <template v-else>{{ d.titel }}</template>
                    <div v-if="d.stand === 'wartet'" class="klein gedaempft" role="status">{{ $t('Paperless verarbeitet das Dokument noch.') }}</div>
                    <div v-else-if="d.stand === 'fehler'" class="fehler">{{ d.fehler ?? $t('Paperless hat die Verarbeitung nicht gemeldet. Sieh dort nach.') }}</div>
                    <div v-else-if="d.datum" class="klein gedaempft">{{ d.datum }}</div>
                </div>
                <div v-if="d.stand !== 'wartet'" class="symbole">
                    <Symbolknopf v-if="d.stand === 'bereit'" name="bearbeiten" :label="$t('Art von :titel ändern', { titel: d.titel })" aria-haspopup="dialog" @click="oeffnen(d, 'art')" />
                    <Symbolknopf name="loeschen" :label="$t(d.stand === 'bereit' ? ':titel lösen' : ':titel entfernen', { titel: d.titel })" aria-haspopup="dialog" @click="oeffnen(d, 'loesen')" />
                </div>
            </div>
            <p v-if="!vertrag.dokumente.length" class="listenteil gedaempft">{{ $t('Noch keine Dokumente verknüpft. Hinzufügen kannst du sie über die drei Punkte oben.') }}</p>
        </section>

        <section class="karte liste">
            <div class="listenkopf"><h2>{{ $t('Verlauf') }}</h2></div>
            <div v-for="e in vertrag.verlauf" :key="e.id" class="zeile knapp"><div class="gedaempft">{{ e.wann }}</div><div class="text">{{ e.text }}</div></div>
        </section>

        <Blatt v-if="dokument?.was === 'art'" :titel="dokument.titel" @schliessen="dokument = null">
            <form class="stapel" @submit.prevent="router.put(`${pfad}/dokumente/${dokument.id}`, { rolle }, behalten)">
                <Feld v-model="rolle" :label="$t('Art des Dokuments')"><option v-for="r in rollen" :key="r.wert" :value="r.wert">{{ r.titel }}</option></Feld>
                <div class="reihe blattfuss">
                    <button type="button" class="knopf" @click="dokument = null">{{ $t('Abbrechen') }}</button>
                    <button class="knopf haupt">{{ $t('Speichern') }}</button>
                </div>
            </form>
        </Blatt>
        <Rueckfrage v-if="dokument?.was === 'loesen'" :titel="dokument.stand === 'bereit' ? $t('Verknüpfung lösen?') : $t('Eintrag entfernen?')" :knopf="dokument.stand === 'bereit' ? $t('Verknüpfung lösen') : $t('Eintrag entfernen')" @ja="router.delete(`${pfad}/dokumente/${dokument.id}`, behalten)" @schliessen="dokument = null">{{ $t(dokument.stand === 'bereit' ? '„:titel“ steht danach nicht mehr bei diesem Vertrag. In Paperless bleibt das Dokument erhalten.' : '„:titel“ steht danach nicht mehr bei diesem Vertrag.', { titel: dokument.titel }) }}</Rueckfrage>
    </div>
</template>
