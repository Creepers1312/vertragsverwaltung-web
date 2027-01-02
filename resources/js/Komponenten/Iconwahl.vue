<script setup>
import { computed, ref } from 'vue';
import Blatt from './Blatt.vue';
import Iconformular from './Iconformular.vue';
import Symbol from './Symbol.vue';

// Feld im Vertragsformular. Ohne eigenes Icon gilt das Symbol der Vertragsart.
const props = defineProps({ icons: { type: Array, required: true }, art: String, fehler: String });
const wert = defineModel();
const offen = ref(null);
const gewaehlt = computed(() => props.icons.find((i) => i.id === wert.value));
const waehlen = (id) => {
    wert.value = id;
    offen.value = null;
};
// Ein hier angelegtes Icon ist gleich ausgewählt: das mit der höchsten Nummer
const angelegt = () => waehlen(Math.max(...props.icons.map((i) => i.id)));
</script>

<template>
    <div class="feld" role="group" :aria-label="$t('Icon')">
        <span>{{ $t('Icon') }}</span>
        <div class="iconwahl">
            <img v-if="gewaehlt" :src="gewaehlt.bild" alt="" class="icon" />
            <Symbol v-else :name="art || 'vertrag'" />
            <span class="name">{{ gewaehlt?.name ?? $t('Symbol der Vertragsart') }}</span>
            <button type="button" class="knopf" aria-haspopup="dialog" @click="offen = 'wahl'">{{ $t('Icon ändern') }}</button>
        </div>
        <span v-if="fehler" class="fehler">{{ fehler }}</span>
        <!-- Außerhalb des Vertragsformulars, denn Formulare dürfen nicht ineinander stehen -->
        <Teleport to="body">
            <Blatt v-if="offen" :key="offen" :titel="offen === 'neu' ? $t('Neues Icon') : $t('Icon auswählen')" @schliessen="offen = null">
                <Iconformular v-if="offen === 'neu'" @gespeichert="angelegt" @abbrechen="offen = 'wahl'" />
                <div v-else class="funktionen">
                    <button type="button" @click="offen = 'neu'"><Symbol name="neu" />{{ $t('Neues Icon') }}</button>
                    <button type="button" :aria-pressed="!gewaehlt" @click="waehlen(null)"><Symbol :name="art || 'vertrag'" /><span class="text">{{ $t('Symbol der Vertragsart') }}</span><Symbol v-if="!gewaehlt" name="ok" /></button>
                    <button v-for="i in icons" :key="i.id" type="button" :aria-pressed="i.id === wert" @click="waehlen(i.id)"><img :src="i.bild" alt="" class="icon" /><span class="text">{{ i.name }}</span><Symbol v-if="i.id === wert" name="ok" /></button>
                </div>
            </Blatt>
        </Teleport>
    </div>
</template>
