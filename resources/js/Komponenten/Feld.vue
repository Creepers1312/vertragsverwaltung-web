<script setup>
import { useId } from 'vue';

defineOptions({ inheritAttrs: false });
defineProps({ label: { type: String, required: true }, fehler: String, hilfe: String, mehrzeilig: Boolean });
const wert = defineModel();
const id = useId();
</script>

<template>
    <div class="feld">
        <label :for="id">{{ label }}</label>
        <!-- Mit Inhalt im Slot wird daraus eine Auswahl -->
        <select v-if="$slots.default" :id="id" v-model="wert" v-bind="$attrs" :aria-invalid="!!fehler" :aria-describedby="fehler || hilfe ? `${id}-text` : undefined"><slot /></select>
        <textarea v-else-if="mehrzeilig" :id="id" v-model="wert" v-bind="$attrs" rows="4" :aria-invalid="!!fehler" :aria-describedby="fehler || hilfe ? `${id}-text` : undefined" />
        <input v-else :id="id" v-model="wert" v-bind="$attrs" :aria-invalid="!!fehler" :aria-describedby="fehler || hilfe ? `${id}-text` : undefined" />
        <span v-if="fehler" :id="`${id}-text`" class="fehler">{{ fehler }}</span>
        <span v-else-if="hilfe" :id="`${id}-text`" class="gedaempft">{{ hilfe }}</span>
    </div>
</template>
