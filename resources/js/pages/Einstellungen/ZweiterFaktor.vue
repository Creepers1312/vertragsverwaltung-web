<script setup>
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import Feld from '../../Komponenten/Feld.vue';
import Seitenkopf from '../../Komponenten/Seitenkopf.vue';

const props = defineProps({ bild: String, schluessel: String, ersatzcodes: Array });
const page = usePage();
const form = useForm({ code: '' });
const datei = computed(() => `data:text/plain;charset=utf-8,${encodeURIComponent(`Ersatzcodes für ${page.props.app?.name ?? 'Vertragsverwaltung'}\nJeder Code gilt einmal.\n\n${props.ersatzcodes?.join('\n')}\n`)}`);
</script>

<template>
    <Head title="Zweiter Faktor" />
    <div class="schmal">
        <Seitenkopf titel="Zweiter Faktor" zurueck="/einstellungen" zurueck-text="Einstellungen" />
        <section v-if="ersatzcodes" class="karte">
            <h2>Deine Ersatzcodes</h2>
            <p>Damit kommst du in dein Konto, wenn dein Handy weg ist. Jeder Code gilt einmal. Bewahre sie nicht nur auf dem Handy auf, sondern zum Beispiel ausgedruckt oder im Passwort-Manager.</p>
            <ul class="codes"><li v-for="c in ersatzcodes" :key="c">{{ c }}</li></ul>
            <p class="klein gedaempft">Wir zeigen sie nur dieses eine Mal.</p>
            <div class="reihe">
                <Link href="/einstellungen" class="knopf haupt">Ich habe sie gesichert</Link>
                <a :href="datei" download="ersatzcodes.txt" class="knopf">Als Datei speichern</a>
            </div>
        </section>
        <section v-else class="karte">
            <h2>Mit deiner App verbinden</h2>
            <p>Scanne das Bild mit deiner Authenticator-App. Sie zeigt danach alle 30 Sekunden einen neuen Code.</p>
            <img :src="bild" alt="QR-Code zum Einrichten" width="220" height="220" class="qr" />
            <p class="klein">Ohne Kamera: Trage diesen Schlüssel in der App ein.<br /><code>{{ schluessel }}</code></p>
            <form class="stapel" @submit.prevent="form.put('/einstellungen/zweiter-faktor', { onError: () => form.reset() })">
                <Feld v-model="form.code" label="Code aus der App" inputmode="numeric" autocomplete="one-time-code" maxlength="7" required :fehler="form.errors.code" />
                <div class="reihe">
                    <button class="knopf haupt" :disabled="form.processing">Einschalten</button>
                    <Link href="/einstellungen" class="knopf">Abbrechen</Link>
                </div>
            </form>
        </section>
    </div>
</template>
