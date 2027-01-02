<script setup>
import { Head, Link, useForm } from '@inertiajs/vue3';
import { ref, useId } from 'vue';
import Feld from '../../Komponenten/Feld.vue';
import Seitenkopf from '../../Komponenten/Seitenkopf.vue';
import { t } from '../../sprache';

const props = defineProps({ vertrag: Object, verbunden: Boolean, fehler: String, typen: Array, endungen: Array, hoechstensMb: Number });
const pfad = `/vertraege/${props.vertrag.id}`;
const form = useForm({ datei: null, titel: '', typ: '' });
const id = useId();
const vorgeschlagen = ref('');

const gewaehlt = (ereignis) => {
    const datei = ereignis.target.files[0] ?? null;
    form.clearErrors();
    form.datei = datei;
    if (!datei) return;
    // Zu große Dateien weist der Server ab, bevor die Anwendung es erklären kann
    if (datei.size > props.hoechstensMb * 1048576) {
        form.setError('datei', t('Die Datei ist zu groß. Möglich sind :mb MB.', { mb: props.hoechstensMb }));
        form.datei = null;
        ereignis.target.value = '';
        return;
    }
    if (form.titel === vorgeschlagen.value) form.titel = vorgeschlagen.value = datei.name.replace(/\.[^.]+$/, '').replaceAll('_', ' ').slice(0, 120);
};
</script>

<template>
    <Head :title="$t('Dokument hochladen')" />
    <div class="schmal">
        <Seitenkopf :titel="$t('Dokument hochladen')" :zurueck="pfad" :zurueck-text="vertrag.name" />
        <section v-if="!verbunden" class="karte">
            <p>{{ $t('Dokumente werden in Paperless abgelegt. Verbinde zuerst deinen eigenen Zugang.') }}</p>
            <div><Link href="/einstellungen/paperless" class="knopf haupt">{{ $t('Zu den Einstellungen') }}</Link></div>
        </section>
        <p v-else-if="fehler" class="fehler" role="alert">{{ fehler }}</p>
        <form v-else class="karte" @submit.prevent="form.post(`${pfad}/hochladen`)">
            <p class="gedaempft">{{ $t('Die Datei wird in Paperless abgelegt und mit diesem Vertrag verknüpft. Dort gehört sie dir.') }} {{ vertrag.privat ? $t('Der Vertrag ist privat, hier siehst nur du das Dokument.') : $t('Hier können alle im Haushalt das Dokument ansehen.') }}</p>
            <div class="feld">
                <label :for="id">{{ $t('Datei') }}</label>
                <input :id="id" class="datei" type="file" :accept="endungen.join(',')" required :aria-invalid="!!form.errors.datei" :aria-describedby="`${id}-text`" @change="gewaehlt" />
                <span :id="`${id}-text`" :class="form.errors.datei ? 'fehler' : 'gedaempft'">{{ form.errors.datei ?? $t('PDF oder Bild, höchstens :mb MB', { mb: hoechstensMb }) }}</span>
            </div>
            <Feld v-model="form.titel" :label="$t('Titel')" required maxlength="120" autocomplete="off" :fehler="form.errors.titel" />
            <Feld v-if="typen.length" v-model="form.typ" :label="$t('Dokumenttyp')" :hilfe="$t('Schlagwörter und weitere Angaben ergänzt du in Paperless.')" :fehler="form.errors.typ">
                <option value="">{{ $t('Paperless entscheiden lassen') }}</option>
                <option v-for="t in typen" :key="t.id" :value="t.id">{{ t.name }}</option>
            </Feld>
            <p v-if="form.progress" class="gedaempft" role="status">{{ form.progress.percentage < 100 ? $t(':percentage % übertragen', { percentage: form.progress.percentage }) : $t('Wird an Paperless weitergegeben') }}</p>
            <div class="reihe">
                <button class="knopf haupt" :disabled="form.processing || !form.datei">{{ $t('Hochladen') }}</button>
                <Link :href="pfad" class="knopf">{{ $t('Abbrechen') }}</Link>
            </div>
        </form>
    </div>
</template>
