<script setup>
import { Link } from '@inertiajs/vue3';
import Symbol from './Symbol.vue';
</script>

<template>
    <!-- Am Smartphone ein runder Knopf unten rechts, in Reichweite des Daumens -->
    <Link href="/vertraege/neu" class="knopf haupt neu"><Symbol name="neu" /><span>Neuer Vertrag</span></Link>
</template>
