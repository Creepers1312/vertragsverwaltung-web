<script setup>
import { Link } from '@inertiajs/vue3';
import Symbol from './Symbol.vue';
</script>

<template>
    <!-- Am Smartphone zeigt der Seitenkopf nur das Plus -->
    <Link href="/vertraege/neu" class="knopf haupt neu"><Symbol name="neu" /><span>{{ $t('Neuer Vertrag') }}</span></Link>
</template>
