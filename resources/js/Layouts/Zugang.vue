<script setup>
import { usePage } from '@inertiajs/vue3';

const page = usePage();
</script>

<template>
    <main class="zugang">
        <div>
            <div class="kopf"><img src="/favicon.svg" alt="" />{{ page.props.app?.name ?? 'Vertragsverwaltung' }}</div>
            <div class="karte">
                <p v-if="page.props.meldung" class="hinweis" role="status">{{ page.props.meldung }}</p>
                <p v-if="page.props.errors?.allgemein" class="fehler" role="alert">{{ page.props.errors.allgemein }}</p>
                <slot />
            </div>
        </div>
    </main>
</template>
