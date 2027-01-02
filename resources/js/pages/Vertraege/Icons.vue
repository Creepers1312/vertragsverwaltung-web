<script setup>
import { Head, router } from '@inertiajs/vue3';
import { ref } from 'vue';
import Blatt from '../../Komponenten/Blatt.vue';
import Iconformular from '../../Komponenten/Iconformular.vue';
import Rueckfrage from '../../Komponenten/Rueckfrage.vue';
import Seitenkopf from '../../Komponenten/Seitenkopf.vue';
import Symbol from '../../Komponenten/Symbol.vue';
import Symbolknopf from '../../Komponenten/Symbolknopf.vue';

defineProps({ icons: Array });
// Gewähltes Icon und was damit geschehen soll: „neu“, „aendern“ oder „loeschen“
const gewaehlt = ref(null);
const loeschen = (id) => router.delete(`/vertraege/icons/${id}`, { preserveScroll: true, onFinish: () => (gewaehlt.value = null) });
</script>

<template>
    <Head :title="$t('Icons')" />
    <div class="schmal">
        <Seitenkopf :titel="$t('Icons')" zurueck="/vertraege" :zurueck-text="$t('Alle Verträge')">
            <button type="button" class="knopf haupt neu" aria-haspopup="dialog" @click="gewaehlt = { was: 'neu' }"><Symbol name="neu" /><span>{{ $t('Neues Icon') }}</span></button>
        </Seitenkopf>
        <section class="karte liste">
            <div v-for="i in icons" :key="i.id" class="person">
                <img :src="i.bild" alt="" class="icon gross" />
                <div class="wer">
                    <div>{{ i.name }}</div>
                    <div class="klein gedaempft">{{ i.vertraege.length ? i.vertraege.join(', ') : $t('Noch bei keinem Vertrag') }}</div>
                </div>
                <div class="symbole">
                    <Symbolknopf name="bearbeiten" :label="$t(':name bearbeiten', { name: i.name })" aria-haspopup="dialog" @click="gewaehlt = { ...i, was: 'aendern' }" />
                    <Symbolknopf name="loeschen" :label="$t(':name löschen', { name: i.name })" aria-haspopup="dialog" @click="gewaehlt = { ...i, was: 'loeschen' }" />
                </div>
            </div>
            <p v-if="!icons.length" class="listenteil gedaempft">{{ $t('Noch keine Icons. Lege eines an und wähle es danach beim Bearbeiten eines Vertrags aus.') }}</p>
        </section>
        <Blatt v-if="gewaehlt?.was === 'neu' || gewaehlt?.was === 'aendern'" :titel="gewaehlt.was === 'neu' ? $t('Neues Icon') : $t('Icon bearbeiten')" @schliessen="gewaehlt = null">
            <Iconformular :icon="gewaehlt.id ? gewaehlt : undefined" @gespeichert="gewaehlt = null" @abbrechen="gewaehlt = null" />
        </Blatt>
        <Rueckfrage v-if="gewaehlt?.was === 'loeschen'" :titel="$t('Icon löschen?')" :knopf="$t('Löschen')" @ja="loeschen(gewaehlt.id)" @schliessen="gewaehlt = null">{{ $t('„:name“ verschwindet für alle im Haushalt. Verträge mit diesem Icon zeigen danach das Symbol ihrer Vertragsart.', { name: gewaehlt.name }) }}</Rueckfrage>
    </div>
</template>
