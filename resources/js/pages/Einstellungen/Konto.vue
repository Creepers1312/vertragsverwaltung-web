<script setup>
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import { ref } from 'vue';
import Feld from '../../Komponenten/Feld.vue';
import Reiter from '../../Komponenten/Reiter.vue';
import Rueckfrage from '../../Komponenten/Rueckfrage.vue';
import Seitenkopf from '../../Komponenten/Seitenkopf.vue';
import Symbolknopf from '../../Komponenten/Symbolknopf.vue';
import Zeile from '../../Komponenten/Zeile.vue';

const props = defineProps({ erinnerungTage: Array, stufen: Array, faktor: Object, emailNeu: Object, geraete: Array, mailAktiv: Boolean });
const page = usePage();
const behalten = { preserveScroll: true };
const profil = useForm({ name: page.props.ich.name });
const erinnerungen = useForm({ tage: [...props.erinnerungTage] });
const tageText = (n) => (n === 1 ? '1 Tag' : `${n} Tage`);
const tageSpeichern = (schliessen) => erinnerungen.put('/einstellungen/erinnerungen', { ...behalten, onSuccess: () => { erinnerungen.defaults(); schliessen(); } });
const passwort = useForm({ aktuell: '', password: '', password_confirmation: '' });
const email = useForm({ email: '', aktuell: '' });
const faktorForm = useForm({ aktuell: '' });
const darstellungen = { dunkel: 'Dunkel', hell: 'Hell', system: 'Wie im Gerät' };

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
    <Head title="Mein Konto" />
    <div class="schmal">
        <Seitenkopf titel="Einstellungen"><template #unten><Reiter /></template></Seitenkopf>
        <section class="karte liste">
            <Zeile titel="Name" hilfe="So sehen dich die anderen im Haushalt.">
                {{ page.props.ich.name }}
                <template #formular="{ schliessen }">
                    <form class="stapel" @submit.prevent="nameSpeichern(schliessen)">
                        <Feld v-model="profil.name" label="Name" autocomplete="name" required maxlength="100" :fehler="profil.errors.name" />
                        <div class="reihe">
                            <button class="knopf haupt" :disabled="profil.processing">Speichern</button>
                            <button type="button" class="knopf" @click="abbrechen(profil, schliessen)">Abbrechen</button>
                        </div>
                    </form>
                </template>
            </Zeile>
            <Zeile titel="E-Mail-Adresse" hilfe="Damit meldest du dich an, und hierhin gehen deine Erinnerungen.">
                {{ page.props.ich.email }}
                <div v-if="emailNeu" class="klein gedaempft stapel knapp">
                    <span>{{ emailNeu.email }} wartet auf Bestätigung. Der Link in der E-Mail gilt bis {{ emailNeu.bis }} Uhr.</span>
                    <div><button type="button" class="knopf" @click="router.delete('/einstellungen/email', behalten)">Nicht ändern</button></div>
                </div>
                <template #formular="{ schliessen }">
                    <form class="stapel" @submit.prevent="emailSpeichern(schliessen)">
                        <Feld v-model="email.email" label="Neue E-Mail-Adresse" type="email" autocomplete="email" required maxlength="255" :fehler="email.errors.email"
                            :hilfe="mailAktiv ? 'Wir schicken dir einen Link dorthin. Erst wenn du ihn bestätigst, gilt die neue Adresse.' : 'Es ist kein Mailserver eingestellt. Die Adresse gilt deshalb sofort, bitte prüfe sie genau.'" />
                        <Feld v-model="email.aktuell" label="Dein Passwort" type="password" autocomplete="current-password" required :fehler="email.errors.aktuell" />
                        <div class="reihe">
                            <button class="knopf haupt" :disabled="email.processing">Adresse ändern</button>
                            <button type="button" class="knopf" @click="abbrechen(email, schliessen)">Abbrechen</button>
                        </div>
                    </form>
                </template>
            </Zeile>
            <Zeile titel="Passwort" hilfe="Beim Ändern werden andere Geräte abgemeldet.">
                <span aria-label="Verborgen">••••••••••</span>
                <template #formular="{ schliessen }">
                    <form class="stapel" @submit.prevent="passwortSpeichern(schliessen)">
                        <input type="email" autocomplete="username" :value="page.props.ich.email" hidden />
                        <Feld v-model="passwort.aktuell" label="Bisheriges Passwort" type="password" autocomplete="current-password" required :fehler="passwort.errors.aktuell" />
                        <Feld v-model="passwort.password" label="Neues Passwort" type="password" autocomplete="new-password" required hilfe="Mindestens 10 Zeichen" :fehler="passwort.errors.password" />
                        <Feld v-model="passwort.password_confirmation" label="Neues Passwort wiederholen" type="password" autocomplete="new-password" required />
                        <div class="reihe">
                            <button class="knopf haupt" :disabled="passwort.processing">Passwort ändern</button>
                            <button type="button" class="knopf" @click="abbrechen(passwort, schliessen)">Abbrechen</button>
                        </div>
                    </form>
                </template>
            </Zeile>
            <Zeile titel="Zweiter Faktor" hilfe="Beim Anmelden fragen wir zusätzlich nach einem Code von deinem Handy." :aendern="faktor ? 'Ändern' : 'Einrichten'">
                <template v-if="faktor">
                    Eingeschaltet seit {{ faktor.seit }}
                    <div class="klein" :class="faktor.ersatzcodes < 3 ? 'fehler' : 'gedaempft'">Noch {{ faktor.ersatzcodes === 1 ? '1 Ersatzcode' : `${faktor.ersatzcodes} Ersatzcodes` }}</div>
                </template>
                <template v-else>Ausgeschaltet</template>
                <template #formular="{ schliessen }">
                    <form class="stapel" @submit.prevent="faktorForm.post(`/einstellungen/zweiter-faktor${faktor ? '/ersatzcodes' : ''}`, behalten)">
                        <input type="email" autocomplete="username" :value="page.props.ich.email" hidden />
                        <p v-if="!faktor" class="klein gedaempft">Du brauchst eine Authenticator-App, zum Beispiel Aegis, 2FAS oder Google Authenticator. Viele Passwort-Manager können das auch.</p>
                        <Feld v-model="faktorForm.aktuell" label="Dein Passwort" type="password" autocomplete="current-password" required :fehler="faktorForm.errors.aktuell" />
                        <div class="reihe">
                            <button class="knopf haupt" :disabled="faktorForm.processing">{{ faktor ? 'Neue Ersatzcodes' : 'Weiter' }}</button>
                            <button v-if="faktor" type="button" class="knopf gefahr" :disabled="faktorForm.processing" @click="faktorForm.delete('/einstellungen/zweiter-faktor', { ...behalten, onSuccess: () => abbrechen(faktorForm, schliessen) })">Ausschalten</button>
                            <button type="button" class="knopf" @click="abbrechen(faktorForm, schliessen)">Abbrechen</button>
                        </div>
                    </form>
                </template>
            </Zeile>
            <Zeile titel="Erinnerungen per E-Mail" hilfe="Für deine privaten Verträge und die, um die du dich kümmerst. Ist niemand zuständig, bekommen sie alle.">
                <template v-if="erinnerungTage.length">{{ erinnerungTage.map(tageText).join(', ') }} vor einer Frist</template>
                <template v-else>Ausgeschaltet</template>
                <div v-if="!mailAktiv" class="klein fehler">Es ist kein Mailserver eingestellt, deshalb kommt nichts an.</div>
                <template #formular="{ schliessen }">
                    <form class="stapel" @submit.prevent="tageSpeichern(schliessen)">
                        <fieldset class="haekchen">
                            <legend class="klein gedaempft">Vor einer Frist erinnern. Ohne Auswahl bekommst du keine E-Mails.</legend>
                            <label v-for="n in stufen" :key="n" class="haken"><input v-model="erinnerungen.tage" type="checkbox" :value="n" />{{ tageText(n) }}</label>
                        </fieldset>
                        <p class="klein gedaempft">Fehlt nach dem Verschicken einer Kündigung die Bestätigung, erinnern wir alle zwei Wochen.</p>
                        <p v-if="Object.keys(erinnerungen.errors).length" class="fehler">Diese Auswahl gibt es nicht.</p>
                        <div class="reihe">
                            <button class="knopf haupt" :disabled="erinnerungen.processing">Speichern</button>
                            <button type="button" class="knopf" @click="abbrechen(erinnerungen, schliessen)">Abbrechen</button>
                        </div>
                    </form>
                </template>
            </Zeile>
            <Zeile titel="Darstellung" hilfe="Gilt nur für dich.">
                <div class="auswahl" role="group" aria-label="Darstellung">
                    <button v-for="(text, wert) in darstellungen" :key="wert" type="button" :aria-pressed="page.props.ich.darstellung === wert" @click="router.put('/einstellungen/darstellung', { darstellung: wert }, behalten)">{{ text }}</button>
                </div>
            </Zeile>
            <!-- Am Computer steht das unten im Menü -->
            <Zeile titel="Angemeldet" class="nur-mobil">
                <div class="reihe">{{ page.props.haushalt.name }}<button type="button" class="knopf" @click="router.post('/abmelden')">Abmelden</button></div>
            </Zeile>
        </section>

        <section class="karte liste">
            <div class="listenkopf">
                <div>
                    <h2>Angemeldete Geräte</h2>
                    <p class="klein gedaempft">Kennst du eines nicht, melde es ab und ändere dein Passwort.</p>
                </div>
                <button v-if="geraete.length > 1" type="button" class="knopf" aria-haspopup="dialog" @click="geraet = 'andere'">Alle anderen abmelden</button>
            </div>
            <div v-for="g in geraete" :key="g.id" class="person geraet">
                <div class="wer">
                    <div>{{ g.name }}</div>
                    <div class="klein gedaempft">{{ g.dieses ? 'Dieses Gerät' : `Zuletzt aktiv am ${g.zuletzt} Uhr` }}{{ g.gemerkt ? ', bleibt angemeldet' : '' }}</div>
                </div>
                <Symbolknopf v-if="!g.dieses" name="weg" :label="`${g.name} abmelden`" aria-haspopup="dialog" @click="geraet = g" />
            </div>
        </section>
        <Rueckfrage v-if="geraet" :titel="geraet === 'andere' ? 'Alle anderen Geräte abmelden?' : 'Gerät abmelden?'" knopf="Abmelden" @ja="geraetAbmelden" @schliessen="geraet = null">
            {{ geraet === 'andere' ? 'Nur dieses Gerät bleibt angemeldet.' : `${geraet.name} ist danach abgemeldet.` }} Dort braucht es wieder dein Passwort.
        </Rueckfrage>
    </div>
</template>
