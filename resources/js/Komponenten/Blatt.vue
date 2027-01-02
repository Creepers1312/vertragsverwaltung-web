<script setup>
import { onBeforeUnmount, onMounted, ref } from 'vue';
import Symbolknopf from './Symbolknopf.vue';

// Fenster über der Seite: am Computer in der Mitte, am Smartphone kommt es von unten.
// Die Zurück-Taste unter Android schließt es wie Escape.
defineProps({ titel: { type: String, required: true } });
const emit = defineEmits(['schliessen']);
const fenster = ref(null);
onMounted(() => fenster.value.showModal());
// Damit der Fokus auf den Knopf zurückkehrt, der es geöffnet hat
onBeforeUnmount(() => fenster.value.close());
</script>

<template>
    <dialog ref="fenster" class="blatt" :aria-label="titel" @close="emit('schliessen')" @click.self="fenster.close()">
        <div class="blattinhalt">
            <div class="blattkopf">
                <h2>{{ titel }}</h2>
                <Symbolknopf name="weg" :label="$t('Schließen')" @click="fenster.close()" />
            </div>
            <slot />
        </div>
    </dialog>
</template>
