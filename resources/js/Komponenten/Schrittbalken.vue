<script setup>
import { computed } from 'vue';

// Zeigt, wie weit man ist. Jeder erreichbare Schritt lässt sich direkt öffnen.
const props = defineProps({ schritte: { type: Array, required: true }, erreichbar: { type: Function, required: true } });
const aktuell = defineModel({ type: Number, required: true });
const titel = computed(() => props.schritte[aktuell.value - 1]);
</script>

<template>
    <nav class="schrittbalken" :aria-label="$t('Schritte')">
        <p class="nur-mobil"><strong>{{ titel }}</strong> <span class="gedaempft">{{ $t('Schritt :nummer von :anzahl', { nummer: aktuell, anzahl: schritte.length }) }}</span></p>
        <ol>
            <li v-for="(s, i) in schritte" :key="s" :class="{ geschafft: i < aktuell }">
                <button type="button" :aria-current="i + 1 === aktuell ? 'step' : undefined" :disabled="!erreichbar(i + 1)" @click="aktuell = i + 1"><span>{{ s }}</span></button>
            </li>
        </ol>
    </nav>
</template>
