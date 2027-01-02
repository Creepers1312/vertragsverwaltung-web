<script setup>
import { Link } from '@inertiajs/vue3';
import Status from './Status.vue';
import Symbol from './Symbol.vue';

defineProps({ v: { type: Object, required: true } });
</script>

<template>
    <Link :href="`/vertraege/${v.id}`" class="vertrag">
        <span class="symbolfeld"><Symbol :name="v.art" /></span>
        <div>
            <strong>{{ v.name }}</strong> <span v-if="v.privat" class="marke">Privat</span>
            <div class="klein gedaempft">{{ [v.anbieter ?? v.artTitel, v.objekt, v.zustaendig].filter(Boolean).join(' · ') }}</div>
        </div>
        <div class="zahl">
            <template v-if="v.monat">{{ v.monat }}<div class="klein gedaempft einheit">im Monat</div></template>
        </div>
        <div class="lage">
            <div>{{ v.titel }}</div>
            <div><Status :v="v" /></div>
        </div>
    </Link>
</template>
