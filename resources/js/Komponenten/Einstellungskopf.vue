<script setup>
import { Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import { mobil } from '../mobil';
import Seitenkopf from './Seitenkopf.vue';

// „Persönlich“ sieht jede Person, „Verwaltung“ nur Verwalter. Neue Bereiche hier einer der beiden Gruppen zuordnen.
const page = usePage();
const gruppen = computed(() => {
    const { verwalter, betreibt, paperless } = page.props.haushalt;
    return [
        { text: 'Persönlich', reiter: [
            { ziel: '/einstellungen', text: 'Mein Konto' },
            { ziel: '/einstellungen/benachrichtigungen', text: 'Benachrichtigungen' },
            ...(paperless ? [{ ziel: '/einstellungen/paperless', text: 'Paperless-Zugang', kurz: 'Paperless' }] : []),
        ] },
        ...(verwalter ? [{ text: 'Verwaltung', reiter: [
            { ziel: '/einstellungen/haushalt', text: 'Haushalt und Personen', kurz: 'Haushalt' },
            { ziel: '/einstellungen/paperless/anbindung', text: 'Paperless-Anbindung', kurz: 'Paperless' },
            // Der Mailserver gilt für alle Haushalte
            ...(betreibt ? [{ ziel: '/einstellungen/mailserver', text: 'E-Mail-Versand', kurz: 'E-Mail' }] : []),
            { ziel: '/einstellungen/erweitert', text: 'Erweitert' },
        ] }] : []),
    ];
});
const pfad = computed(() => page.url.split('?')[0]);
const offen = computed(() => gruppen.value.find((g) => g.reiter.some((r) => r.ziel === pfad.value)) ?? gruppen.value[0]);
</script>

<template>
    <Seitenkopf titel="Einstellungen">
        <nav v-if="gruppen.length > 1" class="auswahl" aria-label="Art der Einstellungen">
            <Link v-for="g in gruppen" :key="g.text" :href="g.reiter[0].ziel" :aria-current="g === offen ? 'true' : undefined">{{ g.text }}</Link>
        </nav>
        <template #unten>
            <nav class="reiter" :aria-label="offen.text">
                <Link v-for="r in offen.reiter" :key="r.ziel" :href="r.ziel" :aria-current="pfad === r.ziel ? 'page' : undefined">{{ (mobil && r.kurz) || r.text }}</Link>
            </nav>
        </template>
    </Seitenkopf>
</template>
