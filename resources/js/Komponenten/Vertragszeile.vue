<script setup>
import { Link } from '@inertiajs/vue3';
import Status from './Status.vue';
import Symbol from './Symbol.vue';
import VertragAktionen from './VertragAktionen.vue';

defineProps({ v: { type: Object, required: true } });
</script>

<template>
    <div class="vertrag">
        <span class="symbolfeld"><img v-if="v.icon" :src="v.icon" alt="" class="icon" /><Symbol v-else :name="v.art" /></span>
        <div>
            <!-- Der Link deckt die ganze Zeile ab, die Symbole liegen darüber -->
            <Link :href="`/vertraege/${v.id}`" class="ganzezeilelink">{{ v.name }}</Link> <span v-if="v.privat" class="marke">{{ $t('Privat') }}</span>
            <div class="klein gedaempft">{{ [v.anbieter ?? v.artTitel, v.objekt, v.zustaendig].filter(Boolean).join(' · ') }}</div>
        </div>
        <div class="zahl">
            <template v-if="v.monat">{{ v.monat }}<div class="klein gedaempft einheit">{{ $t('im Monat') }}</div></template>
        </div>
        <div class="lage">
            <div class="frist">{{ v.titel }}</div>
            <div><Status :v="v" /></div>
            <VertragAktionen :v="v" />
        </div>
    </div>
</template>
