<script setup>
import { Link } from '@inertiajs/vue3';
import Symbol from './Symbol.vue';

// Knopf nur mit Symbol. Der Text steht im Hinweis beim Darüberfahren und für Vorleseprogramme.
defineProps({ name: { type: String, required: true }, label: { type: String, required: true }, href: String });
</script>

<template>
    <Link v-if="href" :href="href" class="symbolknopf" :aria-label="label" :title="label"><Symbol :name="name" /></Link>
    <button v-else type="button" class="symbolknopf" :aria-label="label" :title="label"><Symbol :name="name" /></button>
</template>
