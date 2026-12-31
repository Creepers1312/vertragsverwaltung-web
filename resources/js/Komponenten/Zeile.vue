<script setup>
import { nextTick, ref } from 'vue';

// Eine Einstellung je Zeile. Mit dem Slot „formular“ lässt sie sich an Ort und Stelle ändern.
const props = defineProps({ titel: { type: String, required: true }, hilfe: String, aendern: { type: String, default: 'Ändern' } });
const offen = ref(false);
const zeile = ref(null);
const knopf = ref(null);
const oeffnen = async () => {
    offen.value = true;
    await nextTick();
    zeile.value.querySelector('form input:not([hidden])')?.focus();
};
const schliessen = async () => {
    offen.value = false;
    await nextTick();
    knopf.value?.focus();
};
</script>

<template>
    <div ref="zeile" class="zeile">
        <div class="titel">
            <h3>{{ titel }}</h3>
            <p v-if="hilfe" class="klein gedaempft">{{ hilfe }}</p>
        </div>
        <div v-if="offen" class="wert" @keydown.esc="schliessen"><slot name="formular" :schliessen="schliessen" /></div>
        <div v-else class="wert reihe">
            <div class="text"><slot /></div>
            <button v-if="$slots.formular" ref="knopf" type="button" class="knopf" :aria-label="`${props.titel}: ${aendern}`" @click="oeffnen">{{ aendern }}</button>
        </div>
    </div>
</template>
