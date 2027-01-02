<script setup>
import { computed } from 'vue';

// Ein übersetzter Satz, in dem für einen Platzhalter wie :befehl ein Slot gleichen Namens steht
const props = defineProps({ text: { type: String, required: true } });
const teile = computed(() => props.text.split(/:([a-z]+)/i));
</script>

<template>
    <template v-for="(teil, i) in teile" :key="i"><slot v-if="i % 2" :name="teil" /><template v-else>{{ teil }}</template></template>
</template>
