<script setup>
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import Feld from '../../Komponenten/Feld.vue';
import Reiter from '../../Komponenten/Reiter.vue';
import Seitenkopf from '../../Komponenten/Seitenkopf.vue';
import Zeile from '../../Komponenten/Zeile.vue';

const props = defineProps({ erinnerung: Object, stufen: Array, stunden: Array, mailAktiv: Boolean, mailserver: Object });
const page = usePage();
const behalten = { preserveScroll: true };
const tageText = (n) => (n === 1 ? '1 Tag' : `${n} Tage`);

const fristen = useForm({ tage: [...props.erinnerung.tage] });
const fristenSchliessen = (schliessen) => {
    fristen.defaults({ tage: [...props.erinnerung.tage] });
    fristen.reset();
    fristen.clearErrors();
    schliessen();
};
const speichern = (angabe) => router.put('/einstellungen/erinnerungen', angabe, behalten);

// Nur für Verwalter des Haushalts, der die Anwendung betreibt
const arten = { starttls: 'STARTTLS (üblich, Port 587)', tls: 'SSL/TLS (Port 465)', ohne: 'Keine (nur im eigenen Netz)' };
const artenKurz = { starttls: 'STARTTLS', tls: 'SSL/TLS', ohne: 'unverschlüsselt' };
const werte = () => {
    const { host, port, verschluesselung, benutzer, absender, absendername } = props.mailserver ?? {};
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
const passwortHilfe = computed(() => (props.mailserver?.hatPasswort ? 'Leer lassen, um das gespeicherte zu behalten.' : undefined));
const danach = (schliessen) => ({ ...behalten, onSuccess: () => serverSchliessen(schliessen) });
const test = useForm({});
</script>

<template>
    <Head title="Benachrichtigungen" />
    <div class="schmal">
        <Seitenkopf titel="Einstellungen"><template #unten><Reiter /></template></Seitenkopf>

        <section class="karte liste">
            <div class="listenkopf">
                <div>
                    <h2>Deine Erinnerungen</h2>
                    <p class="klein gedaempft">Höchstens eine E-Mail am Tag an {{ page.props.ich.email }}. Sie betrifft deine privaten Verträge und die, um die du dich kümmerst. Ist niemand zuständig, bekommen sie alle.</p>
                </div>
            </div>
            <p v-if="!mailAktiv" class="fehler listenteil">{{ mailserver ? 'Es ist kein Mailserver eingestellt, deshalb kommt nichts an. Trage ihn weiter unten ein.' : 'Es ist kein Mailserver eingestellt, deshalb kommt nichts an.' }}</p>
            <Zeile titel="Vor einer Frist" hilfe="Damit du rechtzeitig entscheidest.">
                <template v-if="erinnerung.tage.length">{{ erinnerung.tage.map(tageText).join(', ') }} vorher</template>
                <template v-else>Ausgeschaltet</template>
                <template #formular="{ schliessen }">
                    <form class="stapel" @submit.prevent="fristen.put('/einstellungen/erinnerungen', { ...behalten, onSuccess: () => fristenSchliessen(schliessen) })">
                        <fieldset class="haekchen">
                            <legend class="klein gedaempft">Ohne Auswahl bekommst du vor Fristen keine E-Mails.</legend>
                            <label v-for="n in stufen" :key="n" class="haken"><input v-model="fristen.tage" type="checkbox" :value="n" />{{ tageText(n) }}</label>
                        </fieldset>
                        <p v-if="Object.keys(fristen.errors).length" class="fehler">Diese Auswahl gibt es nicht.</p>
                        <div class="reihe">
                            <button class="knopf haupt" :disabled="fristen.processing">Speichern</button>
                            <button type="button" class="knopf" @click="fristenSchliessen(schliessen)">Abbrechen</button>
                        </div>
                    </form>
                </template>
            </Zeile>
            <Zeile titel="Bei laufenden Kündigungen" hilfe="Wenn der letzte Tag zum Verschicken vorbei ist, und alle zwei Wochen, solange die Bestätigung fehlt.">
                <div class="auswahl" role="group" aria-label="Bei laufenden Kündigungen">
                    <button type="button" :aria-pressed="erinnerung.kuendigung" @click="speichern({ kuendigung: true })">An</button>
                    <button type="button" :aria-pressed="!erinnerung.kuendigung" @click="speichern({ kuendigung: false })">Aus</button>
                </div>
            </Zeile>
            <Zeile titel="Uhrzeit" hilfe="Ab dann kommt die E-Mail des Tages.">
                <select class="knopf" aria-label="Uhrzeit" :value="erinnerung.stunde" @change="speichern({ stunde: Number($event.target.value) })">
                    <option v-for="n in stunden" :key="n" :value="n">{{ n }} Uhr</option>
                </select>
            </Zeile>
        </section>

        <section v-if="mailserver" class="karte liste">
            <div class="listenkopf">
                <div>
                    <h2>E-Mail-Versand</h2>
                    <p class="klein gedaempft">Gilt für die ganze Anwendung: Erinnerungen, Einladungen und Links für neue Passwörter. Die Angaben nennt dir dein E-Mail-Anbieter.</p>
                </div>
            </div>
            <Zeile titel="Mailserver" :aendern="mailserver.host ? 'Ändern' : 'Einrichten'">
                <template v-if="mailserver.host">
                    {{ mailserver.host }}
                    <div class="klein gedaempft">Port {{ mailserver.port }}, {{ artenKurz[mailserver.verschluesselung] }}{{ mailserver.benutzer ? `, angemeldet als ${mailserver.benutzer}` : ', ohne Anmeldung' }}</div>
                    <div class="klein gedaempft">Absender: {{ mailserver.absender }}</div>
                    <div v-if="!mailserver.eigene" class="klein gedaempft">Bei der Einrichtung auf dem Server festgelegt</div>
                </template>
                <template v-else>{{ mailAktiv ? 'Auf dem Server festgelegt' : 'Nicht eingerichtet' }}</template>
                <template #formular="{ schliessen }">
                    <form class="stapel" @submit.prevent="server.put('/einstellungen/mailserver', danach(schliessen))">
                        <Feld v-model="server.host" label="Mailserver" maxlength="200" autocomplete="off" autocapitalize="none" spellcheck="false" placeholder="smtp.example.com" hilfe="Leer lassen, um den Versand auszuschalten." :fehler="server.errors.host" />
                        <template v-if="server.host">
                            <Feld v-model="server.verschluesselung" label="Verschlüsselung" :fehler="server.errors.verschluesselung" @change="artWechseln"><option v-for="(text, wert) in arten" :key="wert" :value="wert">{{ text }}</option></Feld>
                            <Feld v-model="server.port" label="Port" type="number" inputmode="numeric" min="1" max="65535" required :fehler="server.errors.port" />
                            <Feld v-model="server.benutzer" label="Benutzer" maxlength="200" autocomplete="off" autocapitalize="none" spellcheck="false" hilfe="Meist die E-Mail-Adresse. Leer lassen, wenn keine Anmeldung nötig ist." :fehler="server.errors.benutzer" />
                            <Feld v-if="server.benutzer" v-model="server.passwort" label="Passwort am Mailserver" type="password" autocomplete="new-password" :hilfe="passwortHilfe" :fehler="server.errors.passwort" />
                            <Feld v-model="server.absender" label="Absenderadresse" type="email" autocomplete="off" required :fehler="server.errors.absender" />
                            <Feld v-model="server.absendername" label="Name des Absenders" maxlength="100" autocomplete="off" :fehler="server.errors.absendername" />
                        </template>
                        <input type="email" autocomplete="username" :value="page.props.ich.email" hidden />
                        <Feld v-model="server.aktuell" label="Dein Passwort für die Vertragsverwaltung" type="password" autocomplete="current-password" required :fehler="server.errors.aktuell" />
                        <div class="reihe">
                            <button class="knopf haupt" :disabled="server.processing">Speichern</button>
                            <button v-if="mailserver.eigene && mailserver.inEnv" type="button" class="knopf" :disabled="server.processing" @click="server.delete('/einstellungen/mailserver', danach(schliessen))">Angaben vom Server nehmen</button>
                            <button type="button" class="knopf" @click="serverSchliessen(schliessen)">Abbrechen</button>
                        </div>
                    </form>
                </template>
            </Zeile>
            <Zeile v-if="mailAktiv" titel="Test-E-Mail" :hilfe="`Geht an ${page.props.ich.email}.`">
                <button type="button" class="knopf" :disabled="test.processing" @click="test.post('/einstellungen/mailserver/test', behalten)">{{ test.processing ? 'Wird gesendet …' : 'Test-E-Mail senden' }}</button>
                <div v-if="test.errors.test" class="testfehler" role="alert">
                    <p class="fehler">{{ test.errors.test }}</p>
                    <p v-if="test.errors.meldung" class="klein gedaempft">{{ test.errors.meldung }}</p>
                </div>
            </Zeile>
        </section>
    </div>
</template>
