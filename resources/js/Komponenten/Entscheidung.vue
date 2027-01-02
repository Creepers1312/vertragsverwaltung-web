<script setup>
import { Link, router, useForm } from '@inertiajs/vue3';
import { computed, nextTick, ref } from 'vue';
import Feld from './Feld.vue';

// Auf der Vertragsseite öffnen sich Formulare direkt, in Listen führt der Knopf dorthin
const props = defineProps({ v: { type: Object, required: true }, voll: Boolean });
const pfad = computed(() => `/vertraege/${props.v.id}`);
const kann = (aktion) => props.v.aktionen.includes(aktion);
const laeuft = ref(false);
const senden = (aktion) =>
    router.put(`${pfad.value}/entscheidung`, { aktion, frist: props.v.datum }, { preserveScroll: true, onStart: () => (laeuft.value = true), onFinish: () => (laeuft.value = false) });

const offen = ref(null);
const formular = ref(null);
const form = useForm({ aktion: '', verschickt_am: '', kuendigung_zum: '', endet_am: '' });
const oeffnen = async (aktion) => {
    Object.assign(form, { aktion, verschickt_am: props.v.heute, kuendigung_zum: props.v.kuendigungZum ?? '', endet_am: props.v.kuendigungZum ?? '' });
    form.clearErrors();
    offen.value = aktion;
    await nextTick();
    formular.value.querySelector('input').focus();
};
const speichern = () => form.put(`${pfad.value}/entscheidung`, { preserveScroll: true, onSuccess: () => (offen.value = null) });
const schritte = { verschickt: 'Ist verschickt', bestaetigt: 'Bestätigung ist da' };
</script>

<template>
    <form v-if="offen" ref="formular" class="stapel" @submit.prevent="speichern">
        <div v-if="offen === 'verschickt'" class="paar breit">
            <Feld v-model="form.verschickt_am" label="Verschickt am" type="date" required min="1950-01-01" :max="v.heute" :fehler="form.errors.verschickt_am" />
            <Feld v-model="form.kuendigung_zum" label="Gekündigt zum" type="date" min="1950-01-01" max="2099-12-31" hilfe="Leer lassen, wenn du zum nächstmöglichen Tag gekündigt hast" :fehler="form.errors.kuendigung_zum" />
        </div>
        <Feld v-else v-model="form.endet_am" label="Vertrag endet am" type="date" required min="1950-01-01" max="2099-12-31" hilfe="Das Datum steht in der Bestätigung" :fehler="form.errors.endet_am" />
        <div class="reihe">
            <button class="knopf haupt" :disabled="form.processing">Speichern</button>
            <button type="button" class="knopf" @click="offen = null">Abbrechen</button>
        </div>
    </form>
    <div v-else-if="v.aktionen.length" class="reihe schritte" :class="{ haftend: voll }">
        <button v-if="kann('behalten')" type="button" class="knopf" :class="{ haupt: voll }" :disabled="laeuft" :aria-label="voll ? undefined : `${v.name} behalten`" @click="senden('behalten')">Behalten</button>
        <template v-for="(text, aktion) in schritte" :key="aktion">
            <button v-if="kann(aktion) && voll" type="button" class="knopf haupt" @click="oeffnen(aktion)">{{ text }}</button>
            <Link v-else-if="kann(aktion)" :href="pfad" class="knopf" :aria-label="`${v.name}: ${text}`">{{ text }}</Link>
        </template>
        <button v-if="kann('kuendigen')" type="button" class="knopf" :disabled="laeuft" :aria-label="voll ? undefined : `${v.name} kündigen`" @click="senden('kuendigen')">Kündigen</button>
        <button v-if="kann('spaeter')" type="button" class="knopf" :disabled="laeuft" :aria-label="voll ? undefined : `${v.name} später entscheiden`" @click="senden('spaeter')">Später</button>
        <button v-if="kann('zuruecknehmen') && voll" type="button" class="knopf" :disabled="laeuft" @click="senden('zuruecknehmen')">Doch behalten</button>
    </div>
</template>
