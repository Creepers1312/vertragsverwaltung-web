<script setup>
defineProps({ v: { type: Object, required: true } });
</script>

<template>
    <span class="marke" :class="v.farbe">{{ v.status }}</span>
</template>
