<script setup>
import { useId } from 'vue';

defineOptions({ inheritAttrs: false });
defineProps({ label: { type: String, required: true }, fehler: String, hilfe: String });
const wert = defineModel();
const id = useId();
</script>

<template>
    <div class="feld">
        <label :for="id">{{ label }}</label>
        <input :id="id" v-model="wert" v-bind="$attrs" :aria-invalid="!!fehler" :aria-describedby="fehler || hilfe ? `${id}-text` : undefined" />
        <span v-if="fehler" :id="`${id}-text`" class="fehler">{{ fehler }}</span>
        <span v-else-if="hilfe" :id="`${id}-text`" class="gedaempft">{{ hilfe }}</span>
    </div>
</template>
