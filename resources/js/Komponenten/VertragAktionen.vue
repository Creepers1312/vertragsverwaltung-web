<script setup>
import { router } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import Rueckfrage from './Rueckfrage.vue';
import Symbolknopf from './Symbolknopf.vue';
import VertragMehr from './VertragMehr.vue';

// Die drei Symbole zu einem Vertrag. Alles außer Bearbeiten und Löschen steht hinter den drei Punkten.
const props = defineProps({ v: { type: Object, required: true } });
const pfad = computed(() => `/vertraege/${props.v.id}`);
const offen = ref(null);
const laeuft = ref(false);
const loeschen = () => router.delete(pfad.value, { preserveScroll: true, onStart: () => (laeuft.value = true), onFinish: () => { laeuft.value = false; offen.value = null; } });
</script>

<template>
    <div class="symbole">
        <Symbolknopf name="bearbeiten" :label="$t(':name bearbeiten', { name: v.name })" :href="`${pfad}/bearbeiten`" />
        <Symbolknopf name="loeschen" :label="$t(':name löschen', { name: v.name })" aria-haspopup="dialog" @click="offen = 'loeschen'" />
        <Symbolknopf name="mehr" :label="$t(':name: weitere Funktionen', { name: v.name })" aria-haspopup="dialog" @click="offen = 'mehr'" />
        <VertragMehr v-if="offen === 'mehr'" :v="v" @schliessen="offen = null" />
        <Rueckfrage v-if="offen === 'loeschen'" :titel="$t('Vertrag löschen?')" :knopf="$t('In den Papierkorb')" :laeuft="laeuft" @ja="loeschen" @schliessen="offen = null">{{ $t('„:name“ kommt in den Papierkorb. Dort kannst du den Vertrag wiederherstellen.', { name: v.name }) }}</Rueckfrage>
    </div>
</template>
