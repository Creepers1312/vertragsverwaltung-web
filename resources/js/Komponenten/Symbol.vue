<script setup>
defineProps({ name: { type: String, required: true } });
const formen = {
    uebersicht: 'M4 4h7v7H4zM13 4h7v4h-7zM13 11h7v9h-7zM4 14h7v6H4z',
    einstellungen: 'M4 7h10M18 7h2M4 17h2M10 17h10M14 5v4M6 15v4',
    vertrag: 'M6 3h8l4 4v14H6zM14 3v4h4M9 12h6M9 16h6',
};
</script>

<template>
    <svg class="symbol" viewBox="0 0 24 24" aria-hidden="true"><path :d="formen[name]" /></svg>
</template>
