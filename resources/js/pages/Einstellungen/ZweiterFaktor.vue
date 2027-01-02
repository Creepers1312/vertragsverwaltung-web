<script setup>
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import Feld from '../../Komponenten/Feld.vue';
import Seitenkopf from '../../Komponenten/Seitenkopf.vue';
import { t } from '../../sprache';

const props = defineProps({ bild: String, schluessel: String, ersatzcodes: Array });
const page = usePage();
const form = useForm({ code: '' });
const text = () => `${t('Ersatzcodes für :name', { name: page.props.app?.name ?? 'Vertragsverwaltung' })}\n${t('Jeder Code gilt einmal.')}\n\n${props.ersatzcodes?.join('\n')}\n`;
const datei = computed(() => `data:text/plain;charset=utf-8,${encodeURIComponent(text())}`);
</script>

<template>
    <Head :title="$t('Zweiter Faktor')" />
    <div class="schmal">
        <Seitenkopf :titel="$t('Zweiter Faktor')" zurueck="/einstellungen" :zurueck-text="$t('Einstellungen')" />
        <section v-if="ersatzcodes" class="karte">
            <h2>{{ $t('Deine Ersatzcodes') }}</h2>
            <p>{{ $t('Damit kommst du in dein Konto, wenn dein Handy weg ist. Jeder Code gilt einmal. Bewahre sie nicht nur auf dem Handy auf, sondern zum Beispiel ausgedruckt oder im Passwort-Manager.') }}</p>
            <ul class="codes"><li v-for="c in ersatzcodes" :key="c">{{ c }}</li></ul>
            <p class="klein gedaempft">{{ $t('Wir zeigen sie nur dieses eine Mal.') }}</p>
            <div class="reihe">
                <Link href="/einstellungen" class="knopf haupt">{{ $t('Ich habe sie gesichert') }}</Link>
                <a :href="datei" download="ersatzcodes.txt" class="knopf">{{ $t('Als Datei speichern') }}</a>
            </div>
        </section>
        <section v-else class="karte">
            <h2>{{ $t('Mit deiner App verbinden') }}</h2>
            <p>{{ $t('Scanne das Bild mit deiner Authenticator-App. Sie zeigt danach alle 30 Sekunden einen neuen Code.') }}</p>
            <img :src="bild" :alt="$t('QR-Code zum Einrichten')" width="220" height="220" class="qr" />
            <p class="klein">{{ $t('Ohne Kamera: Trage diesen Schlüssel in der App ein.') }}<br /><code>{{ schluessel }}</code></p>
            <form class="stapel" @submit.prevent="form.put('/einstellungen/zweiter-faktor', { onError: () => form.reset() })">
                <Feld v-model="form.code" :label="$t('Code aus der App')" inputmode="numeric" autocomplete="one-time-code" maxlength="7" required :fehler="form.errors.code" />
                <div class="reihe">
                    <button class="knopf haupt" :disabled="form.processing">{{ $t('Einschalten') }}</button>
                    <Link href="/einstellungen" class="knopf">{{ $t('Abbrechen') }}</Link>
                </div>
            </form>
        </section>
    </div>
</template>
