<script setup>
import { Head, Link, router } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import Feld from '../../Komponenten/Feld.vue';
import Seitenkopf from '../../Komponenten/Seitenkopf.vue';

const props = defineProps({
    eingerichtet: Boolean, verbunden: Boolean, erkennung: Boolean, fehler: String, suche: String, dokumente: Array, weitere: Number,
    ausgeblendete: Boolean, anzahlAusgeblendet: Number, ziel: Object, vertraege: Array,
});
const seite = computed(() => (props.ziel ? `/vertraege/${props.ziel.id}/dokumente` : '/vertraege/dokumente'));
const suche = ref(props.suche);
const zuordnen = ref(null);
const vertrag = ref('');
const laeuft = ref(false);
const senden = { preserveScroll: true, onStart: () => (laeuft.value = true), onFinish: () => (laeuft.value = false) };

const suchen = () => router.get(seite.value, suche.value.trim() ? { suche: suche.value.trim() } : {}, { preserveState: true });
const verknuepfen = (dokument, id) => router.post(`/vertraege/${id}/dokumente`, { dokument }, senden);
const oeffnen = (id) => {
    zuordnen.value = id;
    vertrag.value = '';
};
const leer = computed(() => {
    if (props.suche) return 'Paperless findet dazu nichts, was du sehen darfst.';
    if (props.ausgeblendete) return 'Es ist kein Dokument ausgeblendet, das du sehen darfst.';
    if (!props.erkennung) return 'Es ist noch nicht festgelegt, woran Verträge in Paperless zu erkennen sind. Du kannst trotzdem oben suchen.';
    return 'Alles zugeordnet.';
});
</script>

<template>
    <Head title="Dokumente aus Paperless" />
    <div class="schmal">
        <Seitenkopf :titel="ziel ? 'Dokument verknüpfen' : 'Dokumente aus Paperless'" :zurueck="ziel ? `/vertraege/${ziel.id}` : '/vertraege'" :zurueck-text="ziel ? ziel.name : 'Alle Verträge'" />

        <section v-if="!verbunden" class="karte">
            <p>{{ eingerichtet ? 'Verbinde zuerst deinen eigenen Paperless-Zugang.' : 'Paperless ist für diesen Haushalt nicht eingerichtet.' }}</p>
            <div><Link href="/einstellungen/paperless" class="knopf haupt">Zu den Einstellungen</Link></div>
        </section>
        <template v-else>
            <p v-if="ziel" class="gedaempft">{{ ziel.privat ? 'Der Vertrag ist privat. Das Dokument siehst hier nur du.' : 'Alle im Haushalt können ein verknüpftes Dokument hier ansehen, auch wenn sie in Paperless keinen Zugriff darauf haben.' }}</p>
            <form class="felder" role="search" @submit.prevent="suchen">
                <Feld v-model="suche" label="In Paperless suchen" type="search" maxlength="200" autocomplete="off" placeholder="Titel oder Inhalt" />
                <button class="knopf unten">Suchen</button>
            </form>
            <p v-if="fehler" class="fehler" role="alert">{{ fehler }}</p>

            <section v-else class="karte liste">
                <div class="listenkopf">
                    <h2>{{ props.suche ? 'Gefunden' : ausgeblendete ? 'Ausgeblendet' : 'Noch nicht zugeordnet' }}</h2>
                    <Link v-if="props.suche || ausgeblendete" :href="seite" class="knopf" @click="suche = ''">Noch nicht zugeordnete</Link>
                    <Link v-else-if="anzahlAusgeblendet && !ziel" :href="`${seite}?ausgeblendete=1`" class="knopf">Ausgeblendete</Link>
                </div>
                <div v-for="d in dokumente" :key="d.id" class="person">
                    <div class="wer">
                        <a :href="`/paperless/${d.id}/ansehen`" target="_blank" rel="noopener">{{ d.titel }}</a>
                        <div class="klein gedaempft">{{ [d.korrespondent, d.typ, d.datum].filter(Boolean).join(' · ') }}</div>
                    </div>
                    <button v-if="ziel" type="button" class="knopf haupt" :disabled="laeuft" :aria-label="`${d.titel} verknüpfen`" @click="verknuepfen(d.id, ziel.id)">Verknüpfen</button>
                    <button v-else-if="ausgeblendete" type="button" class="knopf" :disabled="laeuft" :aria-label="`${d.titel} wieder anzeigen`" @click="router.delete(`/paperless/${d.id}/ausblenden`, senden)">Wieder anzeigen</button>
                    <form v-else-if="zuordnen === d.id" class="stapel" @submit.prevent="verknuepfen(d.id, vertrag)">
                        <Feld v-model="vertrag" label="Zu welchem Vertrag?" required>
                            <option value="" disabled>Bitte wählen</option>
                            <option v-for="v in vertraege" :key="v.id" :value="v.id">{{ [v.name, v.anbieter].filter(Boolean).join(', ') }}</option>
                        </Feld>
                        <p class="klein gedaempft">Wer den Vertrag sieht, kann hier auch das Dokument ansehen.</p>
                        <div class="reihe">
                            <button class="knopf haupt" :disabled="laeuft">Verknüpfen</button>
                            <button type="button" class="knopf" @click="zuordnen = null">Abbrechen</button>
                        </div>
                    </form>
                    <div v-else class="reihe">
                        <Link :href="`/vertraege/neu?dokument=${d.id}`" class="knopf" :aria-label="`Neuer Vertrag aus ${d.titel}`">Neuer Vertrag</Link>
                        <button v-if="vertraege.length" type="button" class="knopf" :aria-label="`${d.titel} einem Vertrag zuordnen`" @click="oeffnen(d.id)">Zuordnen</button>
                        <button v-if="!props.suche" type="button" class="knopf" :disabled="laeuft" :aria-label="`${d.titel} ist kein Vertrag`" @click="router.put(`/paperless/${d.id}/ausblenden`, {}, senden)">Kein Vertrag</button>
                    </div>
                </div>
                <p v-if="!dokumente.length" class="listenteil gedaempft">{{ leer }}</p>
                <p v-if="weitere" class="listenteil gedaempft">{{ weitere }} weitere Dokumente. Mit der Suche findest du sie gezielt.</p>
            </section>
        </template>
    </div>
</template>
