<script setup>
import { Head, useForm, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import Einstellungskopf from '../../Komponenten/Einstellungskopf.vue';
import Feld from '../../Komponenten/Feld.vue';
import Zeile from '../../Komponenten/Zeile.vue';
import { t } from '../../sprache';

const props = defineProps({ mailAktiv: Boolean, mailserver: Object });
const page = usePage();
const behalten = { preserveScroll: true };

const arten = { starttls: t('STARTTLS (üblich, Port 587)'), tls: t('SSL/TLS (Port 465)'), ohne: t('Keine (nur im eigenen Netz)') };
const artenKurz = { starttls: 'STARTTLS', tls: 'SSL/TLS', ohne: t('unverschlüsselt') };
const werte = () => {
    const { host, port, verschluesselung, benutzer, absender, absendername } = props.mailserver;
    return { host: host ?? '', port, verschluesselung, benutzer: benutzer ?? '', passwort: '', absender: absender ?? '', absendername: absendername ?? '', aktuell: '' };
};
const server = useForm(werte());
const serverSchliessen = (schliessen) => {
    server.defaults(werte());
    server.reset();
    server.clearErrors();
    schliessen();
};
// Zum üblichen Port wechseln, einen eigenen aber stehen lassen
const artWechseln = () => {
    if (server.verschluesselung === 'tls' && Number(server.port) === 587) server.port = 465;
    if (server.verschluesselung === 'starttls' && Number(server.port) === 465) server.port = 587;
};
const passwortHilfe = computed(() => (props.mailserver.hatPasswort ? t('Leer lassen, um das gespeicherte zu behalten.') : undefined));
const danach = (schliessen) => ({ ...behalten, onSuccess: () => serverSchliessen(schliessen) });
const test = useForm({});
</script>

<template>
    <Head :title="$t('E-Mail-Versand')" />
    <div class="schmal">
        <Einstellungskopf />

        <section class="karte liste">
            <div class="listenkopf">
                <div>
                    <h2>{{ $t('E-Mail-Versand') }}</h2>
                    <p class="klein gedaempft">{{ $t('Gilt für die ganze Anwendung: Erinnerungen, Einladungen und Links für neue Passwörter. Die Angaben nennt dir dein E-Mail-Anbieter.') }}</p>
                </div>
            </div>
            <Zeile :titel="$t('Mailserver')" :aendern="mailserver.host ? $t('Ändern') : $t('Einrichten')">
                <template v-if="mailserver.host">
                    {{ mailserver.host }}
                    <div class="klein gedaempft">{{ $t(mailserver.benutzer ? 'Port :port, :art, angemeldet als :benutzer' : 'Port :port, :art, ohne Anmeldung', { port: mailserver.port, art: artenKurz[mailserver.verschluesselung], benutzer: mailserver.benutzer }) }}</div>
                    <div class="klein gedaempft">{{ $t('Absender: :absender', { absender: mailserver.absender }) }}</div>
                    <div v-if="!mailserver.eigene" class="klein gedaempft">{{ $t('Bei der Einrichtung auf dem Server festgelegt') }}</div>
                </template>
                <template v-else>{{ mailAktiv ? $t('Auf dem Server festgelegt') : $t('Nicht eingerichtet') }}</template>
                <template #formular="{ schliessen }">
                    <form class="stapel" @submit.prevent="server.put('/einstellungen/mailserver', danach(schliessen))">
                        <Feld v-model="server.host" :label="$t('Mailserver')" maxlength="200" autocomplete="off" autocapitalize="none" spellcheck="false" placeholder="smtp.example.com" :hilfe="$t('Leer lassen, um den Versand auszuschalten.')" :fehler="server.errors.host" />
                        <template v-if="server.host">
                            <Feld v-model="server.verschluesselung" :label="$t('Verschlüsselung')" :fehler="server.errors.verschluesselung" @change="artWechseln"><option v-for="(text, wert) in arten" :key="wert" :value="wert">{{ text }}</option></Feld>
                            <Feld v-model="server.port" :label="$t('Port')" type="number" inputmode="numeric" min="1" max="65535" required :fehler="server.errors.port" />
                            <Feld v-model="server.benutzer" :label="$t('Benutzer')" maxlength="200" autocomplete="off" autocapitalize="none" spellcheck="false" :hilfe="$t('Meist die E-Mail-Adresse. Leer lassen, wenn keine Anmeldung nötig ist.')" :fehler="server.errors.benutzer" />
                            <Feld v-if="server.benutzer" v-model="server.passwort" :label="$t('Passwort am Mailserver')" type="password" autocomplete="new-password" :hilfe="passwortHilfe" :fehler="server.errors.passwort" />
                            <Feld v-model="server.absender" :label="$t('Absenderadresse')" type="email" autocomplete="off" required :fehler="server.errors.absender" />
                            <Feld v-model="server.absendername" :label="$t('Name des Absenders')" maxlength="100" autocomplete="off" :fehler="server.errors.absendername" />
                        </template>
                        <input type="email" autocomplete="username" :value="page.props.ich.email" hidden />
                        <Feld v-model="server.aktuell" :label="$t('Dein Passwort für die Vertragsverwaltung')" type="password" autocomplete="current-password" required :fehler="server.errors.aktuell" />
                        <div class="reihe">
                            <button class="knopf haupt" :disabled="server.processing">{{ $t('Speichern') }}</button>
                            <button v-if="mailserver.eigene && mailserver.inEnv" type="button" class="knopf" :disabled="server.processing" @click="server.delete('/einstellungen/mailserver', danach(schliessen))">{{ $t('Angaben vom Server nehmen') }}</button>
                            <button type="button" class="knopf" @click="serverSchliessen(schliessen)">{{ $t('Abbrechen') }}</button>
                        </div>
                    </form>
                </template>
            </Zeile>
            <Zeile v-if="mailAktiv" :titel="$t('Test-E-Mail')" :hilfe="$t('Geht an :email.', { email: page.props.ich.email })">
                <button type="button" class="knopf" :disabled="test.processing" @click="test.post('/einstellungen/mailserver/test', behalten)">{{ test.processing ? $t('Wird gesendet …') : $t('Test-E-Mail senden') }}</button>
                <div v-if="test.errors.test" class="testfehler" role="alert">
                    <p class="fehler">{{ test.errors.test }}</p>
                    <p v-if="test.errors.meldung" class="klein gedaempft">{{ test.errors.meldung }}</p>
                </div>
            </Zeile>
        </section>
    </div>
</template>
