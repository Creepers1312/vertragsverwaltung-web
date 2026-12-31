<script setup>
import { computed } from 'vue';

const props = defineProps({ v: { type: Object, required: true } });
const status = computed(() => {
    const { fristart, tage, geprueft } = props.v;
    if (fristart === 'fehlt') return ['Unvollständig', 'warnung'];
    if (fristart === 'abgelaufen') return ['Abgelaufen', ''];
    if (fristart === 'datum' && tage <= 90) {
        const text = tage === 0 ? 'Letzter Tag heute' : tage === 1 ? 'Noch 1 Tag' : `Noch ${tage} Tage`;
        return [geprueft ? text : `${text}, ungeprüft`, tage <= 30 ? 'dringend' : 'warnung'];
    }
    return geprueft ? ['Läuft', 'gut'] : ['Frist ungeprüft', 'warnung'];
});
</script>

<template>
    <span class="marke" :class="status[1]">{{ status[0] }}</span>
</template>
