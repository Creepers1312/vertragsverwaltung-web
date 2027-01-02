<script setup>
import { Head, Link, useForm } from '@inertiajs/vue3';
import { ref, useId } from 'vue';
import Feld from '../../Komponenten/Feld.vue';
import Seitenkopf from '../../Komponenten/Seitenkopf.vue';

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
        form.setError('datei', `Die Datei ist zu groß. Möglich sind ${props.hoechstensMb} MB.`);
        form.datei = null;
        ereignis.target.value = '';
        return;
    }
    if (form.titel === vorgeschlagen.value) form.titel = vorgeschlagen.value = datei.name.replace(/\.[^.]+$/, '').replaceAll('_', ' ').slice(0, 120);
};
</script>

<template>
    <Head title="Dokument hochladen" />
    <div class="schmal">
        <Seitenkopf titel="Dokument hochladen" :zurueck="pfad" :zurueck-text="vertrag.name" />
        <section v-if="!verbunden" class="karte">
            <p>Dokumente werden in Paperless abgelegt. Verbinde zuerst deinen eigenen Zugang.</p>
            <div><Link href="/einstellungen/paperless" class="knopf haupt">Zu den Einstellungen</Link></div>
        </section>
        <p v-else-if="fehler" class="fehler" role="alert">{{ fehler }}</p>
        <form v-else class="karte" @submit.prevent="form.post(`${pfad}/hochladen`)">
            <p class="gedaempft">Die Datei wird in Paperless abgelegt und mit diesem Vertrag verknüpft. Dort gehört sie dir. {{ vertrag.privat ? 'Der Vertrag ist privat, hier siehst nur du das Dokument.' : 'Hier können alle im Haushalt das Dokument ansehen.' }}</p>
            <div class="feld">
                <label :for="id">Datei</label>
                <input :id="id" class="datei" type="file" :accept="endungen.join(',')" required :aria-invalid="!!form.errors.datei" :aria-describedby="`${id}-text`" @change="gewaehlt" />
                <span :id="`${id}-text`" :class="form.errors.datei ? 'fehler' : 'gedaempft'">{{ form.errors.datei ?? `PDF oder Bild, höchstens ${hoechstensMb} MB` }}</span>
            </div>
            <Feld v-model="form.titel" label="Titel" required maxlength="120" autocomplete="off" :fehler="form.errors.titel" />
            <Feld v-if="typen.length" v-model="form.typ" label="Dokumenttyp" hilfe="Schlagwörter und weitere Angaben ergänzt du in Paperless." :fehler="form.errors.typ">
                <option value="">Paperless entscheiden lassen</option>
                <option v-for="t in typen" :key="t.id" :value="t.id">{{ t.name }}</option>
            </Feld>
            <p v-if="form.progress" class="gedaempft" role="status">{{ form.progress.percentage < 100 ? `${form.progress.percentage} % übertragen` : 'Wird an Paperless weitergegeben' }}</p>
            <div class="reihe">
                <button class="knopf haupt" :disabled="form.processing || !form.datei">Hochladen</button>
                <Link :href="pfad" class="knopf">Abbrechen</Link>
            </div>
        </form>
    </div>
</template>
