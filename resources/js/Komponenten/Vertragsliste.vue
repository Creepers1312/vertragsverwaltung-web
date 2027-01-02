<script setup>
import Vertragszeile from './Vertragszeile.vue';

defineProps({ titel: { type: String, required: true }, hilfe: String, vertraege: { type: Array, required: true }, leer: String });
</script>

<template>
    <section class="karte liste">
        <div class="listenkopf">
            <div>
                <h2>{{ titel }}</h2>
                <p v-if="hilfe" class="klein gedaempft">{{ hilfe }}</p>
            </div>
        </div>
        <Vertragszeile v-for="v in vertraege" :key="v.id" :v="v" />
        <p v-if="!vertraege.length" class="listenteil gedaempft">{{ leer }}</p>
    </section>
</template>
