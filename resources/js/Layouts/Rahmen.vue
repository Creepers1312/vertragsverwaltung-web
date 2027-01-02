<script setup>
import { Link, router, usePage } from '@inertiajs/vue3';
import { watchEffect } from 'vue';
import Meldungen from '../Komponenten/Meldungen.vue';
import Symbol from '../Komponenten/Symbol.vue';
import { t } from '../sprache';

const page = usePage();
const menue = [
    { ziel: '/', text: t('Übersicht'), symbol: 'uebersicht' },
    { ziel: '/vertraege', text: t('Verträge'), symbol: 'vertraege' },
    { ziel: '/termine', text: t('Termine'), symbol: 'termine' },
    { ziel: '/kosten', text: t('Kosten'), symbol: 'kosten' },
    { ziel: '/einstellungen', text: t('Einstellungen'), symbol: 'einstellungen' },
];
const hier = (ziel) => {
    const pfad = page.url.split('?')[0];
    return pfad === ziel || (ziel !== '/' && pfad.startsWith(`${ziel}/`));
};
watchEffect(() => (document.documentElement.dataset.darstellung = page.props.ich?.darstellung ?? 'dunkel'));
</script>

<template>
    <div class="rahmen">
        <div class="seite">
            <div class="haushalt"><div>{{ $t('Haushalt') }}</div><strong>{{ page.props.haushalt?.name }}</strong></div>
            <nav class="menue" :aria-label="$t('Bereiche')">
                <Link v-for="m in menue" :key="m.ziel" :href="m.ziel" :aria-current="hier(m.ziel) ? 'page' : undefined">
                    <Symbol :name="m.symbol" />{{ m.text }}
                </Link>
            </nav>
            <div class="konto">
                <span>{{ page.props.ich?.name }}</span>
                <button class="knopf" type="button" @click="router.post('/abmelden')">{{ $t('Abmelden') }}</button>
            </div>
        </div>
        <div class="inhalt">
            <main><slot /></main>
        </div>
        <Meldungen />
    </div>
</template>
