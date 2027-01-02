<script setup>
import { Link } from '@inertiajs/vue3';
import Symbol from './Symbol.vue';

// Bleibt beim Scrollen oben stehen. Im Slot stehen die wichtigsten Knöpfe, in „unten“ zum Beispiel Reiter oder Suche.
defineProps({ titel: { type: String, required: true }, hilfe: String, zurueck: String, zurueckText: String, icon: String });
</script>

<template>
    <header class="seitenkopf">
        <div class="kopfzeile">
            <Link v-if="zurueck" :href="zurueck" class="zurueck"><Symbol name="zurueck" /><span>{{ zurueckText }}</span></Link>
            <img v-if="icon" :src="icon" alt="" class="icon gross" />
            <div class="kopftext">
                <h1>{{ titel }}</h1>
                <p v-if="hilfe" class="gedaempft">{{ hilfe }}</p>
            </div>
            <slot />
        </div>
        <slot name="unten" />
    </header>
</template>
