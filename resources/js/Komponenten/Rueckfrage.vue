<script setup>
import Blatt from './Blatt.vue';

// Vor allem, was etwas entfernt
defineProps({ titel: { type: String, required: true }, knopf: { type: String, required: true }, laeuft: Boolean });
const emit = defineEmits(['ja', 'schliessen']);
</script>

<template>
    <Blatt :titel="titel" @schliessen="emit('schliessen')">
        <p class="gedaempft"><slot /></p>
        <div class="reihe blattfuss">
            <button type="button" class="knopf" @click="emit('schliessen')">{{ $t('Abbrechen') }}</button>
            <button type="button" class="knopf gefahr" :disabled="laeuft" @click="emit('ja')">{{ knopf }}</button>
        </div>
    </Blatt>
</template>
