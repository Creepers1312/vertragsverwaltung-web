<script setup>
import Entscheidung from './Entscheidung.vue';
import Vertragszeile from './Vertragszeile.vue';

// Mit „entscheiden“ stehen Folge und Knöpfe direkt unter jeder Zeile
defineProps({ titel: { type: String, required: true }, hilfe: String, vertraege: { type: Array, required: true }, entscheiden: Boolean, leer: String });
</script>

<template>
    <section class="karte liste">
        <div class="listenkopf">
            <div>
                <h2>{{ titel }}</h2>
                <p v-if="hilfe" class="klein gedaempft">{{ hilfe }}</p>
            </div>
        </div>
        <div v-for="v in vertraege" :key="v.id">
            <Vertragszeile :v="v" />
            <div v-if="entscheiden" class="folge">
                <p>{{ v.folge }}</p>
                <Entscheidung :v="v" />
            </div>
        </div>
        <p v-if="!vertraege.length" class="listenteil gedaempft">{{ leer }}</p>
    </section>
</template>
