<script setup>
import { Head, Link, router, useForm, usePage, usePoll } from '@inertiajs/vue3';
import { computed, ref, watchEffect } from 'vue';
import Blatt from '../../Komponenten/Blatt.vue';
import Feld from '../../Komponenten/Feld.vue';
import Reiter from '../../Komponenten/Reiter.vue';
import Seitenkopf from '../../Komponenten/Seitenkopf.vue';
import Symbolknopf from '../../Komponenten/Symbolknopf.vue';
import Zeile from '../../Komponenten/Zeile.vue';

const props = defineProps({ sicherung: Object, protokoll: Object, filter: String, bereiche: Array, protokollTage: Number });
const page = usePage();
const behalten = { preserveScroll: true, preserveState: true };

// Aufträge erledigt ein eigener Dienst, deshalb nachsehen, bis er fertig ist
const offen = computed(() => !!props.sicherung && (props.sicherung.auftraege.sichert || props.sicherung.auftraege.loescht.length > 0));
const { start, stop } = usePoll(4000, { only: ['sicherung', 'protokoll'] }, { autoStart: false });
watchEffect(() => (offen.value ? start() : stop()), { flush: 'post' });

const KURZ = 5;
const alle = ref(false);
const dateien = computed(() => (alle.value ? props.sicherung.dateien : props.sicherung.dateien.slice(0, KURZ)));
const tageText = (n) => (n ? `Die letzten ${n} behalten` : 'Ausgeschaltet');

const sichern = useForm({});
const aufbewahrung = useForm({ tage: props.sicherung?.tage ?? 0, aktuell: '' });
const aufbewahrungSchliessen = (schliessen) => {
    aufbewahrung.defaults({ tage: props.sicherung.tage, aktuell: '' });
    aufbewahrung.reset();
    aufbewahrung.clearErrors();
    schliessen();
};

// Gewählte Sicherung: „mehr“ zeigt den Befehl zum Zurückspielen, „weg“ die Rückfrage zum Löschen
const aktion = ref(null);
const loeschen = useForm({ datei: '', aktuell: '' });
const oeffnen = (art, { datei, zeit }) => {
    loeschen.reset();
    loeschen.clearErrors();
    loeschen.datei = datei;
    aktion.value = { art, datei, zeit };
};
const loeschenSenden = () => loeschen.delete('/einstellungen/sicherungen', { ...behalten, onSuccess: () => (aktion.value = null) });

const adresse = (seite) => {
    const teile = new URLSearchParams();
    if (props.filter) teile.set('bereich', props.filter);
    if (seite > 1) teile.set('seite', seite);
    return `/einstellungen/erweitert${teile.size ? `?${teile}` : ''}`;
};
const filtern = (ereignis) => router.get('/einstellungen/erweitert', ereignis.target.value ? { bereich: ereignis.target.value } : {}, { ...behalten, only: ['protokoll', 'filter'] });
const stufen = { warnung: 'Auffällig', fehler: 'Fehler' };
</script>

<template>
    <Head title="Erweitert" />
    <div class="schmal">
        <Seitenkopf titel="Einstellungen"><template #unten><Reiter /></template></Seitenkopf>

        <section v-if="sicherung" class="karte liste">
            <div class="listenkopf">
                <div>
                    <h2>Sicherungen</h2>
                    <p class="klein gedaempft">Alle Daten der Anwendung, auch private Verträge. Deshalb gibt es sie nur auf dem Server und nicht zum Herunterladen.</p>
                </div>
                <button type="button" class="knopf haupt" :disabled="sicherung.auftraege.sichert || sichern.processing" @click="sichern.post('/einstellungen/sicherungen', behalten)">{{ sicherung.auftraege.sichert ? 'Wird gesichert …' : 'Jetzt sichern' }}</button>
            </div>
            <p v-if="sicherung.auftraege.langsam" class="fehler listenteil" role="alert">Das dauert länger als üblich. Auf dem Server zeigt <code>./deploy.sh status</code>, ob der Dienst für Sicherungen läuft.</p>
            <p v-else-if="sicherung.auftraege.fehler && !offen" class="fehler listenteil" role="alert">{{ sicherung.auftraege.fehler }} Auf dem Server zeigt <code>./deploy.sh logs sicherung</code> den Grund.</p>
            <Zeile titel="Letzte Sicherung">
                {{ sicherung.zuletzt }}
                <div v-if="sicherung.fehlt" class="klein fehler">Seit mehr als zwei Tagen gab es keine Sicherung.</div>
            </Zeile>
            <Zeile titel="Tägliche Sicherung" hilfe="Jeden Tag ab 3 Uhr.">
                {{ tageText(sicherung.tage) }}
                <template #formular="{ schliessen }">
                    <form class="stapel" @submit.prevent="aufbewahrung.put('/einstellungen/sicherungen/aufbewahrung', { ...behalten, onSuccess: () => aufbewahrungSchliessen(schliessen) })">
                        <input type="email" autocomplete="username" :value="page.props.ich.email" hidden />
                        <Feld v-model="aufbewahrung.tage" label="Tägliche Sicherungen" :fehler="aufbewahrung.errors.tage"><option v-for="n in sicherung.stufen" :key="n" :value="n">{{ tageText(n) }}</option></Feld>
                        <p v-if="aufbewahrung.tage && aufbewahrung.tage < sicherung.tage" class="klein gedaempft">Ältere tägliche Sicherungen werden nach der nächsten Sicherung gelöscht.</p>
                        <Feld v-model="aufbewahrung.aktuell" label="Dein Passwort" type="password" autocomplete="current-password" required :fehler="aufbewahrung.errors.aktuell" />
                        <div class="reihe">
                            <button class="knopf haupt" :disabled="aufbewahrung.processing">Speichern</button>
                            <button type="button" class="knopf" @click="aufbewahrungSchliessen(schliessen)">Abbrechen</button>
                        </div>
                    </form>
                </template>
            </Zeile>

            <p v-if="!sicherung.dateien.length" class="listenteil gedaempft">Noch keine Sicherung in der Liste. Neue Dateien erscheinen nach höchstens zehn Minuten.</p>
            <div v-for="d in dateien" :key="d.datei" class="person sicherung">
                <div class="wer">
                    <div>{{ d.zeit }}</div>
                    <div class="klein gedaempft">{{ d.anlass }}, {{ d.groesse }}</div>
                </div>
                <span v-if="sicherung.auftraege.loescht.includes(d.datei)" class="marke">Wird gelöscht …</span>
                <div v-else class="symbole">
                    <Symbolknopf v-if="!d.neueste" name="loeschen" :label="`Sicherung vom ${d.zeit} löschen`" aria-haspopup="dialog" @click="oeffnen('weg', d)" />
                    <Symbolknopf name="mehr" :label="`Sicherung vom ${d.zeit}: weitere Funktionen`" aria-haspopup="dialog" @click="oeffnen('mehr', d)" />
                </div>
            </div>
            <div v-if="sicherung.dateien.length > KURZ" class="listenteil">
                <button type="button" class="knopf" @click="alle = !alle">{{ alle ? 'Weniger anzeigen' : `Alle ${sicherung.dateien.length} anzeigen` }}</button>
            </div>
        </section>

        <section class="karte liste">
            <div class="listenkopf">
                <div>
                    <h2>Protokoll</h2>
                    <p class="klein gedaempft">Anmeldungen, Änderungen und Fehler der letzten {{ protokollTage }} Tage. Verträge kommen hier nicht vor.</p>
                </div>
                <select class="knopf" aria-label="Protokoll filtern" :value="filter" @change="filtern">
                    <option value="">Alles</option>
                    <option value="probleme">Nur Auffälliges und Fehler</option>
                    <option v-for="b in bereiche" :key="b.wert" :value="b.wert">{{ b.titel }}</option>
                </select>
            </div>
            <p v-if="!protokoll.eintraege.length" class="listenteil gedaempft">Hier gibt es keine Einträge.</p>
            <div v-for="e in protokoll.eintraege" :key="e.id" class="eintrag">
                <div class="klein gedaempft"><span>{{ e.zeit }}</span><span>{{ e.bereich }}</span></div>
                <div>
                    <div>{{ e.text }}</div>
                    <div v-if="e.details" class="klein gedaempft">{{ e.details }}</div>
                </div>
                <span v-if="stufen[e.stufe]" class="stand" :class="e.stufe === 'fehler' ? 'dringend' : 'warnung'">{{ stufen[e.stufe] }}</span>
            </div>
            <div v-if="protokoll.seite > 1 || protokoll.mehr" class="listenteil reihe">
                <Link v-if="protokoll.seite > 1" class="knopf" :href="adresse(protokoll.seite - 1)" :only="['protokoll']" preserve-scroll preserve-state>Neuere</Link>
                <Link v-if="protokoll.mehr" class="knopf" :href="adresse(protokoll.seite + 1)" :only="['protokoll']" preserve-scroll preserve-state>Ältere</Link>
            </div>
            <p v-if="sicherung" class="listenteil klein gedaempft">Ausführliche technische Meldungen zeigt auf dem Server <code>./deploy.sh logs</code>.</p>
        </section>

        <Blatt v-if="aktion" :titel="`Sicherung vom ${aktion.zeit}`" @schliessen="aktion = null">
            <template v-if="aktion.art === 'mehr'">
                <h3>Zurückspielen</h3>
                <p class="klein gedaempft">Das ersetzt alle heutigen Daten und geht deshalb nur auf dem Server, im Ordner der Anwendung. Der jetzige Stand wird vorher gesichert.</p>
                <code class="befehl">./deploy.sh restore {{ sicherung.ordner }}/{{ aktion.datei }}</code>
            </template>
            <form v-else class="stapel" @submit.prevent="loeschenSenden">
                <input type="email" autocomplete="username" :value="page.props.ich.email" hidden />
                <p class="gedaempft">Diese Sicherung lässt sich danach nicht wiederherstellen.</p>
                <Feld v-model="loeschen.aktuell" label="Dein Passwort" type="password" autocomplete="current-password" required :fehler="loeschen.errors.aktuell ?? loeschen.errors.datei" />
                <div class="reihe blattfuss">
                    <button type="button" class="knopf" @click="aktion = null">Abbrechen</button>
                    <button class="knopf gefahr" :disabled="loeschen.processing">Endgültig löschen</button>
                </div>
            </form>
        </Blatt>
    </div>
</template>
