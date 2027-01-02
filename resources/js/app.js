import '@fontsource/inter/latin-400.css';
import '@fontsource/inter/latin-500.css';
import '@fontsource/inter/latin-600.css';
import { createInertiaApp } from '@inertiajs/vue3';
import { createApp, h } from 'vue';
import Rahmen from './Layouts/Rahmen.vue';
import Zugang from './Layouts/Zugang.vue';
import { laden, t } from './sprache';

const seiten = import.meta.glob('./pages/**/*.vue', { eager: true });

createInertiaApp({
    title: (titel) => (titel ? `${titel} · Vertragsverwaltung` : 'Vertragsverwaltung'),
    resolve: async (name, page) => {
        await laden(page?.props.sprache);
        const seite = seiten[`./pages/${name}.vue`].default;
        seite.layout ??= name.startsWith('Zugang/') || name === 'Fehler' ? Zugang : Rahmen;
        return seite;
    },
    setup: ({ el, App, props, plugin }) => {
        const app = createApp({ render: () => h(App, props) }).use(plugin);
        app.config.globalProperties.$t = t;
        app.mount(el);
    },
    // Eigene Gestaltung in app.css, damit die Content-Security-Policy ohne unsafe-inline auskommt
    progress: { includeCSS: false },
});
