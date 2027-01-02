<script setup>
import { Link, usePage } from '@inertiajs/vue3';
import { mobil } from '../mobil';

const page = usePage();
const reiter = [
    { ziel: '/einstellungen', text: 'Mein Konto', kurz: 'Konto' },
    { ziel: '/einstellungen/benachrichtigungen', text: 'Benachrichtigungen', kurz: 'E-Mails' },
    { ziel: '/einstellungen/haushalt', text: 'Haushalt und Personen', kurz: 'Haushalt' },
    { ziel: '/einstellungen/paperless', text: 'Paperless' },
    // Sicherungen und Protokoll
    ...(page.props.haushalt.verwalter ? [{ ziel: '/einstellungen/erweitert', text: 'Erweitert' }] : []),
];
</script>

<template>
    <nav class="reiter" aria-label="Einstellungen">
        <Link v-for="r in reiter" :key="r.ziel" :href="r.ziel" :aria-current="page.url.split('?')[0] === r.ziel ? 'page' : undefined">{{ (mobil && r.kurz) || r.text }}</Link>
    </nav>
</template>
