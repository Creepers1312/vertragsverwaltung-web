<script setup>
import { Link, router, usePage } from '@inertiajs/vue3';
import { watchEffect } from 'vue';
import Symbol from '../Komponenten/Symbol.vue';

const page = usePage();
const menue = [
    { ziel: '/', text: 'Übersicht', symbol: 'uebersicht' },
    { ziel: '/vertraege', text: 'Verträge', symbol: 'vertraege' },
    { ziel: '/termine', text: 'Termine', symbol: 'termine' },
    { ziel: '/kosten', text: 'Kosten', symbol: 'kosten' },
    { ziel: '/einstellungen', text: 'Einstellungen', symbol: 'einstellungen' },
];
const hier = (ziel) => {
    const pfad = page.url.split('?')[0];
    return pfad === ziel || (ziel !== '/' && pfad.startsWith(`${ziel}/`));
};
watchEffect(() => (document.documentElement.dataset.darstellung = page.props.ich?.darstellung ?? 'dunkel'));
</script>

<template>
    <div class="rahmen">
        <header class="seite">
            <div class="haushalt"><div>Haushalt</div><strong>{{ page.props.haushalt?.name }}</strong></div>
            <nav class="menue" aria-label="Bereiche">
                <Link v-for="m in menue" :key="m.ziel" :href="m.ziel" :aria-current="hier(m.ziel) ? 'page' : undefined">
                    <Symbol :name="m.symbol" />{{ m.text }}
                </Link>
            </nav>
        </header>
        <div class="inhalt">
            <div class="leiste">
                <span>{{ page.props.ich?.name }}</span>
                <button class="knopf" type="button" @click="router.post('/abmelden')">Abmelden</button>
            </div>
            <main>
                <p v-if="page.props.meldung" class="hinweis" role="status">{{ page.props.meldung }}</p>
                <p v-if="page.props.errors?.allgemein" class="fehler" role="alert">{{ page.props.errors.allgemein }}</p>
                <slot />
            </main>
        </div>
    </div>
</template>
