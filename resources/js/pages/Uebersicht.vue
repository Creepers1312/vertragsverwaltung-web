<script setup>
import { Head, usePage } from '@inertiajs/vue3';
import Symbol from '../Komponenten/Symbol.vue';

const page = usePage();
</script>

<template>
    <Head title="Übersicht" />
    <h1>Hallo {{ page.props.ich.name }}</h1>
    <section class="karte">
        <span class="symbolfeld"><Symbol name="vertrag" /></span>
        <h2>Noch keine Verträge</h2>
        <p class="gedaempft">Hier stehen bald die Verträge, bei denen eine Entscheidung ansteht. Das Erfassen von Verträgen kommt mit dem nächsten Entwicklungsschritt.</p>
    </section>
</template>
