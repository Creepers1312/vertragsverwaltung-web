<script setup>
import { useForm } from '@inertiajs/vue3';
import { ref, useId } from 'vue';
import Feld from './Feld.vue';
import { t } from '../sprache';

// Neues Icon oder ein vorhandenes ändern. Steht in einem Blatt.
const props = defineProps({ icon: Object });
const emit = defineEmits(['gespeichert', 'abbrechen']);
const form = useForm({ name: props.icon?.name ?? '', bild: null });
const id = useId();
const auswahl = ref(null);

// Der Browser verkleinert das Bild und macht ein PNG daraus. So kommen weder große Dateien noch SVG mit Skripten
// oder Aufnahmeorte aus Fotos auf den Server. Dieselbe Größe prüft IconController.
const KANTE = 128;
const lesen = (datei) =>
    new Promise((fertig, fehler) => {
        const leser = new FileReader();
        leser.onload = () => fertig(leser.result);
        leser.onerror = fehler;
        leser.readAsDataURL(datei);
    });
const verkleinern = async (datei) => {
    const bild = new Image();
    bild.src = await lesen(datei);
    await bild.decode();
    // Ein SVG ohne eigene Maße meldet je nach Browser 0
    const [b, h] = [bild.naturalWidth || KANTE, bild.naturalHeight || KANTE];
    const faktor = KANTE / Math.max(b, h);
    const flaeche = document.createElement('canvas');
    flaeche.width = flaeche.height = KANTE;
    const stift = flaeche.getContext('2d');
    stift.imageSmoothingQuality = 'high';
    stift.drawImage(bild, (KANTE - b * faktor) / 2, (KANTE - h * faktor) / 2, b * faktor, h * faktor);
    return flaeche.toDataURL('image/png');
};
const gewaehlt = async (e) => {
    const datei = e.target.files[0];
    if (!datei) return;
    form.clearErrors('bild');
    try {
        form.bild = await verkleinern(datei);
        form.name ||= datei.name.replace(/\.[^.]+$/, '').slice(0, 60);
    } catch {
        form.bild = null;
        form.setError('bild', t('Dieses Bild lässt sich nicht verwenden. Möglich sind PNG, JPG, WebP und SVG.'));
    }
    // Damit sich dieselbe Datei noch einmal wählen lässt
    e.target.value = '';
};
const speichern = () =>
    form[props.icon ? 'put' : 'post'](`/vertraege/icons${props.icon ? `/${props.icon.id}` : ''}`, { preserveScroll: true, preserveState: true, onSuccess: () => emit('gespeichert') });
</script>

<template>
    <form class="stapel" @submit.prevent="speichern">
        <div class="feld">
            <label :for="id">{{ $t('Bild') }}</label>
            <div class="iconwahl">
                <img v-if="form.bild || icon" :src="form.bild ?? icon.bild" :alt="$t('Vorschau')" class="icon gross" />
                <button type="button" class="knopf" @click="auswahl.click()">{{ form.bild || icon ? $t('Anderes Bild') : $t('Bild auswählen') }}</button>
                <input :id="id" ref="auswahl" type="file" accept="image/png,image/jpeg,image/webp,image/svg+xml" hidden @change="gewaehlt" />
            </div>
            <span v-if="form.errors.bild" class="fehler" role="alert">{{ form.errors.bild }}</span>
            <span v-else class="gedaempft">{{ $t('Am besten quadratisch, zum Beispiel das Logo des Anbieters.') }}</span>
        </div>
        <Feld v-model="form.name" :label="$t('Name')" required maxlength="60" autocomplete="off" :hilfe="$t('Icons sehen alle im Haushalt.')" :fehler="form.errors.name" />
        <div class="reihe blattfuss">
            <button type="button" class="knopf" @click="emit('abbrechen')">{{ $t('Abbrechen') }}</button>
            <button class="knopf haupt" :disabled="form.processing">{{ $t('Speichern') }}</button>
        </div>
    </form>
</template>
