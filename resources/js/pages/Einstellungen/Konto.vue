<script setup>
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import { ref } from 'vue';
import Einstellungskopf from '../../Komponenten/Einstellungskopf.vue';
import Feld from '../../Komponenten/Feld.vue';
import Rueckfrage from '../../Komponenten/Rueckfrage.vue';
import Symbolknopf from '../../Komponenten/Symbolknopf.vue';
import Zeile from '../../Komponenten/Zeile.vue';
import { t } from '../../sprache';

defineProps({ faktor: Object, emailNeu: Object, geraete: Array, mailAktiv: Boolean, sprachen: Object });
const page = usePage();
const behalten = { preserveScroll: true };
const profil = useForm({ name: page.props.ich.name });
const passwort = useForm({ aktuell: '', password: '', password_confirmation: '' });
const email = useForm({ email: '', aktuell: '' });
const faktorForm = useForm({ aktuell: '' });
const darstellungen = { dunkel: t('Dunkel'), hell: t('Hell'), system: t('Wie im Gerät') };

const abbrechen = (form, schliessen) => {
    form.reset();
    form.clearErrors();
    schliessen();
};
const nameSpeichern = (schliessen) => profil.put('/einstellungen/profil', { ...behalten, onSuccess: () => { profil.defaults(); schliessen(); } });
const emailSpeichern = (schliessen) => email.put('/einstellungen/email', { ...behalten, onSuccess: () => abbrechen(email, schliessen) });
const passwortSpeichern = (schliessen) => passwort.put('/einstellungen/passwort', { ...behalten, onSuccess: () => abbrechen(passwort, schliessen) });

// Gewähltes Gerät, oder „andere“ für alle außer diesem
const geraet = ref(null);
const geraetAbmelden = () => router.delete(`/einstellungen/geraete${geraet.value === 'andere' ? '' : `/${geraet.value.id}`}`, { ...behalten, onFinish: () => (geraet.value = null) });
</script>

<template>
    <Head :title="$t('Mein Konto')" />
    <div class="schmal">
        <Einstellungskopf />
        <section class="karte liste">
            <Zeile :titel="$t('Name')" :hilfe="$t('So sehen dich die anderen im Haushalt.')">
                {{ page.props.ich.name }}
                <template #formular="{ schliessen }">
                    <form class="stapel" @submit.prevent="nameSpeichern(schliessen)">
                        <Feld v-model="profil.name" :label="$t('Name')" autocomplete="name" required maxlength="100" :fehler="profil.errors.name" />
                        <div class="reihe">
                            <button class="knopf haupt" :disabled="profil.processing">{{ $t('Speichern') }}</button>
                            <button type="button" class="knopf" @click="abbrechen(profil, schliessen)">{{ $t('Abbrechen') }}</button>
                        </div>
                    </form>
                </template>
            </Zeile>
            <Zeile :titel="$t('E-Mail-Adresse')" :hilfe="$t('Damit meldest du dich an, und hierhin gehen deine Erinnerungen.')">
                {{ page.props.ich.email }}
                <div v-if="emailNeu" class="klein gedaempft stapel knapp">
                    <span>{{ $t(':email wartet auf Bestätigung. Der Link in der E-Mail gilt bis :bis.', { email: emailNeu.email, bis: emailNeu.bis }) }}</span>
                    <div><button type="button" class="knopf" @click="router.delete('/einstellungen/email', behalten)">{{ $t('Nicht ändern') }}</button></div>
                </div>
                <template #formular="{ schliessen }">
                    <form class="stapel" @submit.prevent="emailSpeichern(schliessen)">
                        <Feld v-model="email.email" :label="$t('Neue E-Mail-Adresse')" type="email" autocomplete="email" required maxlength="255" :fehler="email.errors.email"
                            :hilfe="mailAktiv ? $t('Wir schicken dir einen Link dorthin. Erst wenn du ihn bestätigst, gilt die neue Adresse.') : $t('Es ist kein Mailserver eingestellt. Die Adresse gilt deshalb sofort, bitte prüfe sie genau.')" />
                        <Feld v-model="email.aktuell" :label="$t('Dein Passwort')" type="password" autocomplete="current-password" required :fehler="email.errors.aktuell" />
                        <div class="reihe">
                            <button class="knopf haupt" :disabled="email.processing">{{ $t('Adresse ändern') }}</button>
                            <button type="button" class="knopf" @click="abbrechen(email, schliessen)">{{ $t('Abbrechen') }}</button>
                        </div>
                    </form>
                </template>
            </Zeile>
            <Zeile :titel="$t('Passwort')" :hilfe="$t('Beim Ändern werden andere Geräte abgemeldet.')">
                <span :aria-label="$t('Verborgen')">••••••••••</span>
                <template #formular="{ schliessen }">
                    <form class="stapel" @submit.prevent="passwortSpeichern(schliessen)">
                        <input type="email" autocomplete="username" :value="page.props.ich.email" hidden />
                        <Feld v-model="passwort.aktuell" :label="$t('Bisheriges Passwort')" type="password" autocomplete="current-password" required :fehler="passwort.errors.aktuell" />
                        <Feld v-model="passwort.password" :label="$t('Neues Passwort')" type="password" autocomplete="new-password" required :hilfe="$t('Mindestens 10 Zeichen')" :fehler="passwort.errors.password" />
                        <Feld v-model="passwort.password_confirmation" :label="$t('Neues Passwort wiederholen')" type="password" autocomplete="new-password" required />
                        <div class="reihe">
                            <button class="knopf haupt" :disabled="passwort.processing">{{ $t('Passwort ändern') }}</button>
                            <button type="button" class="knopf" @click="abbrechen(passwort, schliessen)">{{ $t('Abbrechen') }}</button>
                        </div>
                    </form>
                </template>
            </Zeile>
            <Zeile :titel="$t('Zweiter Faktor')" :hilfe="$t('Beim Anmelden fragen wir zusätzlich nach einem Code von deinem Handy.')" :aendern="faktor ? $t('Ändern') : $t('Einrichten')">
                <template v-if="faktor">
                    {{ $t('Eingeschaltet seit :seit', { seit: faktor.seit }) }}
                    <div class="klein" :class="faktor.ersatzcodes < 3 ? 'fehler' : 'gedaempft'">{{ faktor.ersatzcodes === 1 ? $t('Noch 1 Ersatzcode') : $t('Noch :anzahl Ersatzcodes', { anzahl: faktor.ersatzcodes }) }}</div>
                </template>
                <template v-else>{{ $t('Ausgeschaltet') }}</template>
                <template #formular="{ schliessen }">
                    <form class="stapel" @submit.prevent="faktorForm.post(`/einstellungen/zweiter-faktor${faktor ? '/ersatzcodes' : ''}`, behalten)">
                        <input type="email" autocomplete="username" :value="page.props.ich.email" hidden />
                        <p v-if="!faktor" class="klein gedaempft">{{ $t('Du brauchst eine Authenticator-App, zum Beispiel Aegis, 2FAS oder Google Authenticator. Viele Passwort-Manager können das auch.') }}</p>
                        <Feld v-model="faktorForm.aktuell" :label="$t('Dein Passwort')" type="password" autocomplete="current-password" required :fehler="faktorForm.errors.aktuell" />
                        <div class="reihe">
                            <button class="knopf haupt" :disabled="faktorForm.processing">{{ faktor ? $t('Neue Ersatzcodes') : $t('Weiter') }}</button>
                            <button v-if="faktor" type="button" class="knopf gefahr" :disabled="faktorForm.processing" @click="faktorForm.delete('/einstellungen/zweiter-faktor', { ...behalten, onSuccess: () => abbrechen(faktorForm, schliessen) })">{{ $t('Ausschalten') }}</button>
                            <button type="button" class="knopf" @click="abbrechen(faktorForm, schliessen)">{{ $t('Abbrechen') }}</button>
                        </div>
                    </form>
                </template>
            </Zeile>
            <Zeile :titel="$t('Sprache')" :hilfe="$t('Für die Oberfläche und deine E-Mails.')">
                <div class="auswahl" role="group" :aria-label="$t('Sprache')">
                    <button v-for="(name, wert) in sprachen" :key="wert" type="button" :lang="wert" :aria-pressed="page.props.sprache === wert" @click="router.put('/einstellungen/sprache', { sprache: wert })">{{ name }}</button>
                </div>
            </Zeile>
            <Zeile :titel="$t('Darstellung')" :hilfe="$t('Gilt nur für dich.')">
                <div class="auswahl" role="group" :aria-label="$t('Darstellung')">
                    <button v-for="(text, wert) in darstellungen" :key="wert" type="button" :aria-pressed="page.props.ich.darstellung === wert" @click="router.put('/einstellungen/darstellung', { darstellung: wert }, behalten)">{{ text }}</button>
                </div>
            </Zeile>
            <!-- Am Computer steht das unten im Menü -->
            <Zeile :titel="$t('Angemeldet')" class="nur-mobil">
                <div class="reihe">{{ page.props.haushalt.name }}<button type="button" class="knopf" @click="router.post('/abmelden')">{{ $t('Abmelden') }}</button></div>
            </Zeile>
        </section>

        <section class="karte liste">
            <div class="listenkopf">
                <div>
                    <h2>{{ $t('Angemeldete Geräte') }}</h2>
                    <p class="klein gedaempft">{{ $t('Kennst du eines nicht, melde es ab und ändere dein Passwort.') }}</p>
                </div>
                <button v-if="geraete.length > 1" type="button" class="knopf" aria-haspopup="dialog" @click="geraet = 'andere'">{{ $t('Alle anderen abmelden') }}</button>
            </div>
            <div v-for="g in geraete" :key="g.id" class="person geraet">
                <div class="wer">
                    <div>{{ g.name }}</div>
                    <div class="klein gedaempft">{{ [g.dieses ? $t('Dieses Gerät') : $t('Zuletzt aktiv am :zuletzt', { zuletzt: g.zuletzt }), g.gemerkt && $t('bleibt angemeldet')].filter(Boolean).join(', ') }}</div>
                </div>
                <Symbolknopf v-if="!g.dieses" name="weg" :label="$t(':name abmelden', { name: g.name })" aria-haspopup="dialog" @click="geraet = g" />
            </div>
        </section>
        <Rueckfrage v-if="geraet" :titel="geraet === 'andere' ? $t('Alle anderen Geräte abmelden?') : $t('Gerät abmelden?')" :knopf="$t('Abmelden')" @ja="geraetAbmelden" @schliessen="geraet = null">
            {{ geraet === 'andere' ? $t('Nur dieses Gerät bleibt angemeldet. Die anderen brauchen wieder dein Passwort.') : $t(':name ist danach abgemeldet. Dort braucht es wieder dein Passwort.', { name: geraet.name }) }}
        </Rueckfrage>
    </div>
</template>
