<script setup>
import Feld from './Feld.vue';

defineProps({ stati: { type: Object, required: true }, arten: { type: Array, required: true } });
const status = defineModel('status');
const art = defineModel('art');
</script>

<template>
    <Feld v-model="status" :label="$t('Status')">
        <option v-for="(s, wert) in stati" :key="wert" :value="wert">{{ s.titel }}</option>
    </Feld>
    <Feld v-model="art" :label="$t('Vertragsart')">
        <option value="">{{ $t('Alle Arten') }}</option>
        <option v-for="a in arten" :key="a.wert" :value="a.wert">{{ a.titel }}</option>
    </Feld>
</template>
