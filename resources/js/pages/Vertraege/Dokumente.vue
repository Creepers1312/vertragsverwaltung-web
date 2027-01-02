<script setup>
import { Head, Link, router } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import Blatt from '../../Komponenten/Blatt.vue';
import Feld from '../../Komponenten/Feld.vue';
import Seitenkopf from '../../Komponenten/Seitenkopf.vue';
import Symbol from '../../Komponenten/Symbol.vue';
import Symbolknopf from '../../Komponenten/Symbolknopf.vue';
import { t } from '../../sprache';

const props = defineProps({
    eingerichtet: Boolean, verbunden: Boolean, erkennung: Boolean, fehler: String, suche: String, dokumente: Array, weitere: Number,
    ausgeblendete: Boolean, anzahlAusgeblendet: Number, ziel: Object, vertraege: Array,
});
const seite = computed(() => (props.ziel ? `/vertraege/${props.ziel.id}/dokumente` : '/vertraege/dokumente'));
const suche = ref(props.suche);
const gewaehlt = ref(null);
const zuordnen = ref(false);
const vertrag = ref('');
const laeuft = ref(false);
const senden = { preserveScroll: true, onStart: () => (laeuft.value = true), onFinish: () => { laeuft.value = false; gewaehlt.value = null; } };

const suchen = () => router.get(seite.value, suche.value.trim() ? { suche: suche.value.trim() } : {}, { preserveState: true });
const verknuepfen = (dokument, id) => router.post(`/vertraege/${id}/dokumente`, { dokument }, senden);
const oeffnen = (d) => {
    gewaehlt.value = d;
    zuordnen.value = false;
    vertrag.value = '';
};
const leer = computed(() => {
    if (props.suche) return t('Paperless findet dazu nichts, was du sehen darfst.');
    if (props.ausgeblendete) return t('Es ist kein Dokument ausgeblendet, das du sehen darfst.');
    if (!props.erkennung) return t('Es ist noch nicht festgelegt, woran Verträge in Paperless zu erkennen sind. Du kannst trotzdem oben suchen.');
    return t('Alles zugeordnet.');
});
</script>

<template>
    <Head :title="$t('Dokumente aus Paperless')" />
    <div class="schmal">
        <Seitenkopf :titel="ziel ? $t('Dokument verknüpfen') : $t('Dokumente aus Paperless')" :zurueck="ziel ? `/vertraege/${ziel.id}` : '/vertraege'" :zurueck-text="ziel ? ziel.name : $t('Alle Verträge')" />

        <section v-if="!verbunden" class="karte">
            <p>{{ eingerichtet ? $t('Verbinde zuerst deinen eigenen Paperless-Zugang.') : $t('Paperless ist für diesen Haushalt nicht eingerichtet.') }}</p>
            <div><Link href="/einstellungen/paperless" class="knopf haupt">{{ $t('Zu den Einstellungen') }}</Link></div>
        </section>
        <template v-else>
            <p v-if="ziel" class="gedaempft">{{ ziel.privat ? $t('Der Vertrag ist privat. Das Dokument siehst hier nur du.') : $t('Alle im Haushalt können ein verknüpftes Dokument hier ansehen, auch wenn sie in Paperless keinen Zugriff darauf haben.') }}</p>
            <form class="felder" role="search" @submit.prevent="suchen">
                <Feld v-model="suche" :label="$t('In Paperless suchen')" type="search" maxlength="200" autocomplete="off" :placeholder="$t('Titel oder Inhalt')" />
                <button class="knopf unten">{{ $t('Suchen') }}</button>
            </form>
            <p v-if="fehler" class="fehler" role="alert">{{ fehler }}</p>

            <section v-else class="karte liste">
                <div class="listenkopf">
                    <h2>{{ props.suche ? $t('Gefunden') : ausgeblendete ? $t('Ausgeblendet') : $t('Noch nicht zugeordnet') }}</h2>
                    <Link v-if="props.suche || ausgeblendete" :href="seite" class="knopf" @click="suche = ''">{{ $t('Noch nicht zugeordnete') }}</Link>
                    <Link v-else-if="anzahlAusgeblendet && !ziel" :href="`${seite}?ausgeblendete=1`" class="knopf">{{ $t('Ausgeblendete') }}</Link>
                </div>
                <div v-for="d in dokumente" :key="d.id" class="person">
                    <div class="wer">
                        <a :href="`/paperless/${d.id}/ansehen`" target="_blank" rel="noopener">{{ d.titel }}</a>
                        <div class="klein gedaempft">{{ [d.korrespondent, d.typ, d.datum].filter(Boolean).join(' · ') }}</div>
                    </div>
                    <button v-if="ziel" type="button" class="knopf haupt" :disabled="laeuft" :aria-label="$t(':titel verknüpfen', { titel: d.titel })" @click="verknuepfen(d.id, ziel.id)">{{ $t('Verknüpfen') }}</button>
                    <Symbolknopf v-else name="mehr" :label="$t(':titel: weitere Funktionen', { titel: d.titel })" aria-haspopup="dialog" @click="oeffnen(d)" />
                </div>
                <p v-if="!dokumente.length" class="listenteil gedaempft">{{ leer }}</p>
                <p v-if="weitere" class="listenteil gedaempft">{{ $t(':anzahl weitere Dokumente. Mit der Suche findest du sie gezielt.', { anzahl: weitere }) }}</p>
            </section>
        </template>
        <Blatt v-if="gewaehlt" :titel="gewaehlt.titel" @schliessen="gewaehlt = null">
            <form v-if="zuordnen" class="stapel" @submit.prevent="verknuepfen(gewaehlt.id, vertrag)">
                <Feld v-model="vertrag" :label="$t('Zu welchem Vertrag?')" required>
                    <option value="" disabled>{{ $t('Bitte wählen') }}</option>
                    <option v-for="v in vertraege" :key="v.id" :value="v.id">{{ [v.name, v.anbieter].filter(Boolean).join(', ') }}</option>
                </Feld>
                <p class="klein gedaempft">{{ $t('Wer den Vertrag sieht, kann hier auch das Dokument ansehen.') }}</p>
                <div class="reihe blattfuss">
                    <button type="button" class="knopf" @click="zuordnen = false">{{ $t('Zurück') }}</button>
                    <button class="knopf haupt" :disabled="laeuft">{{ $t('Verknüpfen') }}</button>
                </div>
            </form>
            <div v-else class="funktionen">
                <button v-if="ausgeblendete" type="button" :disabled="laeuft" @click="router.delete(`/paperless/${gewaehlt.id}/ausblenden`, senden)"><Symbol name="rueckgaengig" />{{ $t('Wieder anzeigen') }}</button>
                <template v-else>
                    <Link :href="`/vertraege/neu?dokument=${gewaehlt.id}`"><Symbol name="neu" />{{ $t('Neuen Vertrag anlegen') }}</Link>
                    <button v-if="vertraege.length" type="button" @click="zuordnen = true"><Symbol name="vertraege" />{{ $t('Einem Vertrag zuordnen') }}</button>
                    <button v-if="!props.suche" type="button" :disabled="laeuft" @click="router.put(`/paperless/${gewaehlt.id}/ausblenden`, {}, senden)"><Symbol name="weg" />{{ $t('Ist kein Vertrag') }}</button>
                </template>
            </div>
        </Blatt>
    </div>
</template>
