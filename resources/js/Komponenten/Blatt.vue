<script setup>
import { onMounted, ref } from 'vue';
import Symbol from './Symbol.vue';

// Fenster, das am Smartphone von unten hereinkommt. Die Zurück-Taste unter Android schließt es wie Escape.
defineProps({ ariaLabel: { type: String, required: true } });
const emit = defineEmits(['schliessen']);
const fenster = ref(null);
onMounted(() => fenster.value.showModal());
</script>

<template>
    <dialog ref="fenster" class="blatt" :aria-label="ariaLabel" @close="emit('schliessen')" @click.self="fenster.close()">
        <div class="blattinhalt">
            <div class="blattkopf">
                <h2>{{ ariaLabel }}</h2>
                <button type="button" class="schliessen" :aria-label="`${ariaLabel} schließen`" @click="fenster.close()"><Symbol name="weg" /></button>
            </div>
            <slot />
        </div>
    </dialog>
</template>
