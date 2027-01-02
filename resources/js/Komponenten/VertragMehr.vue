<script setup>
import { Link, router, useForm, usePage } from '@inertiajs/vue3';
import { computed, nextTick, ref } from 'vue';
import Blatt from './Blatt.vue';
import Feld from './Feld.vue';
import Status from './Status.vue';
import Symbol from './Symbol.vue';

const props = defineProps({ v: { type: Object, required: true } });
const emit = defineEmits(['schliessen']);
const page = usePage();
const pfad = computed(() => `/vertraege/${props.v.id}`);

// Reihenfolge und Namen der Schritte. Welche gerade möglich sind, bestimmt der Server.
const schritte = [
    { aktion: 'behalten', text: 'Behalten', symbol: 'ok' },
    { aktion: 'verschickt', text: 'Ist verschickt', symbol: 'verschickt', formular: true },
    { aktion: 'bestaetigt', text: 'Bestätigung ist da', symbol: 'ok', formular: true },
    { aktion: 'kuendigen', text: 'Kündigen', symbol: 'weg' },
    { aktion: 'spaeter', text: 'Später entscheiden', symbol: 'spaeter' },
    { aktion: 'zuruecknehmen', text: 'Doch behalten', symbol: 'rueckgaengig' },
];
const moeglich = computed(() => schritte.filter((s) => props.v.aktionen.includes(s.aktion)));

const laeuft = ref(false);
// Meldungen und Fehler zeigt der Rahmen, deshalb danach immer schließen
const senden = (ziel, daten = {}) =>
    router.put(`${pfad.value}/${ziel}`, daten, { preserveScroll: true, onStart: () => (laeuft.value = true), onFinish: () => emit('schliessen') });

const offen = ref(null);
const formular = ref(null);
const form = useForm({ aktion: '', verschickt_am: '', kuendigung_zum: '', endet_am: '' });
const waehlen = async ({ aktion, formular: mitFormular }) => {
    if (!mitFormular) return senden('entscheidung', { aktion, frist: props.v.datum });
    Object.assign(form, { aktion, verschickt_am: props.v.heute, kuendigung_zum: props.v.kuendigungZum ?? '', endet_am: props.v.kuendigungZum ?? '' });
    offen.value = aktion;
    await nextTick();
    formular.value.querySelector('input').focus();
};
const speichern = () =>
    form.put(`${pfad.value}/entscheidung`, { preserveScroll: true, onSuccess: () => emit('schliessen'), onError: (fehler) => fehler.allgemein && emit('schliessen') });
</script>

<template>
    <Blatt :titel="v.name" @schliessen="emit('schliessen')">
        <div class="reihe weit"><strong>{{ v.titel }}</strong><Status :v="v" /></div>
        <p class="klein gedaempft">{{ v.folge }}</p>
        <form v-if="offen" ref="formular" class="stapel" @submit.prevent="speichern">
            <template v-if="offen === 'verschickt'">
                <Feld v-model="form.verschickt_am" label="Verschickt am" type="date" required min="1950-01-01" :max="v.heute" :fehler="form.errors.verschickt_am" />
                <Feld v-model="form.kuendigung_zum" label="Gekündigt zum" type="date" min="1950-01-01" max="2099-12-31" hilfe="Leer lassen, wenn du zum nächstmöglichen Tag gekündigt hast" :fehler="form.errors.kuendigung_zum" />
            </template>
            <Feld v-else v-model="form.endet_am" label="Vertrag endet am" type="date" required min="1950-01-01" max="2099-12-31" hilfe="Das Datum steht in der Bestätigung" :fehler="form.errors.endet_am" />
            <div class="reihe blattfuss">
                <button type="button" class="knopf" @click="offen = null">Zurück</button>
                <button class="knopf haupt" :disabled="form.processing">Speichern</button>
            </div>
        </form>
        <div v-else class="funktionen">
            <button v-for="s in moeglich" :key="s.aktion" type="button" :disabled="laeuft" @click="waehlen(s)"><Symbol :name="s.symbol" />{{ s.text }}</button>
            <button v-if="v.pruefen && !v.unvollstaendig" type="button" :disabled="laeuft" @click="senden('geprueft')"><Symbol name="pruefen" />Angaben stimmen</button>
            <template v-if="page.props.haushalt.paperless">
                <Link :href="`${pfad}/hochladen`"><Symbol name="hochladen" />Dokument hochladen</Link>
                <Link :href="`${pfad}/dokumente`"><Symbol name="vertrag" />Dokument aus Paperless verknüpfen</Link>
            </template>
            <p v-if="!moeglich.length && !(v.pruefen && !v.unvollstaendig) && !page.props.haushalt.paperless" class="gedaempft">Im Moment gibt es hier nichts zu tun.</p>
        </div>
    </Blatt>
</template>
