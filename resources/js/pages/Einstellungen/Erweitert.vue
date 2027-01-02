<script setup>
import { Head, Link, router, useForm, usePage, usePoll } from '@inertiajs/vue3';
import { computed, ref, watchEffect } from 'vue';
import Blatt from '../../Komponenten/Blatt.vue';
import Einstellungskopf from '../../Komponenten/Einstellungskopf.vue';
import Feld from '../../Komponenten/Feld.vue';
import Symbolknopf from '../../Komponenten/Symbolknopf.vue';
import Zeile from '../../Komponenten/Zeile.vue';
import { t } from '../../sprache';
import Satz from '../../Komponenten/Satz.vue';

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
const tageText = (n) => (n ? t('Die letzten :n behalten', { n }) : t('Ausgeschaltet'));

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
const stufen = { warnung: t('Auffällig'), fehler: t('Fehler') };
</script>

<template>
    <Head :title="$t('Erweitert')" />
    <div class="schmal">
        <Einstellungskopf />

        <section v-if="sicherung" class="karte liste">
            <div class="listenkopf">
                <div>
                    <h2>{{ $t('Sicherungen') }}</h2>
                    <p class="klein gedaempft">{{ $t('Alle Daten der Anwendung, auch private Verträge. Deshalb gibt es sie nur auf dem Server und nicht zum Herunterladen.') }}</p>
                </div>
                <button type="button" class="knopf haupt" :disabled="sicherung.auftraege.sichert || sichern.processing" @click="sichern.post('/einstellungen/sicherungen', behalten)">{{ sicherung.auftraege.sichert ? $t('Wird gesichert …') : $t('Jetzt sichern') }}</button>
            </div>
            <p v-if="sicherung.auftraege.langsam" class="fehler listenteil" role="alert"><Satz :text="$t('Das dauert länger als üblich. Auf dem Server zeigt :befehl, ob der Dienst für Sicherungen läuft.')"><template #befehl><code>./deploy.sh status</code></template></Satz></p>
            <p v-else-if="sicherung.auftraege.fehler && !offen" class="fehler listenteil" role="alert">{{ sicherung.auftraege.fehler }} <Satz :text="$t('Auf dem Server zeigt :befehl den Grund.')"><template #befehl><code>./deploy.sh logs sicherung</code></template></Satz></p>
            <Zeile :titel="$t('Letzte Sicherung')">
                {{ sicherung.zuletzt }}
                <div v-if="sicherung.fehlt" class="klein fehler">{{ $t('Seit mehr als zwei Tagen gab es keine Sicherung.') }}</div>
            </Zeile>
            <Zeile :titel="$t('Tägliche Sicherung')" :hilfe="$t('Jeden Tag ab 3 Uhr.')">
                {{ tageText(sicherung.tage) }}
                <template #formular="{ schliessen }">
                    <form class="stapel" @submit.prevent="aufbewahrung.put('/einstellungen/sicherungen/aufbewahrung', { ...behalten, onSuccess: () => aufbewahrungSchliessen(schliessen) })">
                        <input type="email" autocomplete="username" :value="page.props.ich.email" hidden />
                        <Feld v-model="aufbewahrung.tage" :label="$t('Tägliche Sicherungen')" :fehler="aufbewahrung.errors.tage"><option v-for="n in sicherung.stufen" :key="n" :value="n">{{ tageText(n) }}</option></Feld>
                        <p v-if="aufbewahrung.tage && aufbewahrung.tage < sicherung.tage" class="klein gedaempft">{{ $t('Ältere tägliche Sicherungen werden nach der nächsten Sicherung gelöscht.') }}</p>
                        <Feld v-model="aufbewahrung.aktuell" :label="$t('Dein Passwort')" type="password" autocomplete="current-password" required :fehler="aufbewahrung.errors.aktuell" />
                        <div class="reihe">
                            <button class="knopf haupt" :disabled="aufbewahrung.processing">{{ $t('Speichern') }}</button>
                            <button type="button" class="knopf" @click="aufbewahrungSchliessen(schliessen)">{{ $t('Abbrechen') }}</button>
                        </div>
                    </form>
                </template>
            </Zeile>

            <p v-if="!sicherung.dateien.length" class="listenteil gedaempft">{{ $t('Noch keine Sicherung in der Liste. Neue Dateien erscheinen nach höchstens zehn Minuten.') }}</p>
            <div v-for="d in dateien" :key="d.datei" class="person sicherung">
                <div class="wer">
                    <div>{{ d.zeit }}</div>
                    <div class="klein gedaempft">{{ d.anlass }}, {{ d.groesse }}</div>
                </div>
                <span v-if="sicherung.auftraege.loescht.includes(d.datei)" class="marke">{{ $t('Wird gelöscht …') }}</span>
                <div v-else class="symbole">
                    <Symbolknopf v-if="!d.neueste" name="loeschen" :label="$t('Sicherung vom :zeit löschen', { zeit: d.zeit })" aria-haspopup="dialog" @click="oeffnen('weg', d)" />
                    <Symbolknopf name="mehr" :label="$t('Sicherung vom :zeit: weitere Funktionen', { zeit: d.zeit })" aria-haspopup="dialog" @click="oeffnen('mehr', d)" />
                </div>
            </div>
            <div v-if="sicherung.dateien.length > KURZ" class="listenteil">
                <button type="button" class="knopf" @click="alle = !alle">{{ alle ? $t('Weniger anzeigen') : $t('Alle :anzahl anzeigen', { anzahl: sicherung.dateien.length }) }}</button>
            </div>
        </section>

        <section class="karte liste">
            <div class="listenkopf">
                <div>
                    <h2>{{ $t('Protokoll') }}</h2>
                    <p class="klein gedaempft">{{ $t('Anmeldungen, Änderungen und Fehler der letzten :protokolltage Tage. Verträge kommen hier nicht vor.', { protokolltage: protokollTage }) }}</p>
                </div>
                <select class="knopf" :aria-label="$t('Protokoll filtern')" :value="filter" @change="filtern">
                    <option value="">{{ $t('Alles') }}</option>
                    <option value="probleme">{{ $t('Nur Auffälliges und Fehler') }}</option>
                    <option v-for="b in bereiche" :key="b.wert" :value="b.wert">{{ b.titel }}</option>
                </select>
            </div>
            <p v-if="!protokoll.eintraege.length" class="listenteil gedaempft">{{ $t('Hier gibt es keine Einträge.') }}</p>
            <div v-for="e in protokoll.eintraege" :key="e.id" class="eintrag">
                <div class="klein gedaempft"><span>{{ e.zeit }}</span><span>{{ e.bereich }}</span></div>
                <div>
                    <div>{{ e.text }}</div>
                    <div v-if="e.details" class="klein gedaempft">{{ e.details }}</div>
                </div>
                <span v-if="stufen[e.stufe]" class="stand" :class="e.stufe === 'fehler' ? 'dringend' : 'warnung'">{{ stufen[e.stufe] }}</span>
            </div>
            <div v-if="protokoll.seite > 1 || protokoll.mehr" class="listenteil reihe">
                <Link v-if="protokoll.seite > 1" class="knopf" :href="adresse(protokoll.seite - 1)" :only="['protokoll']" preserve-scroll preserve-state>{{ $t('Neuere') }}</Link>
                <Link v-if="protokoll.mehr" class="knopf" :href="adresse(protokoll.seite + 1)" :only="['protokoll']" preserve-scroll preserve-state>{{ $t('Ältere') }}</Link>
            </div>
            <p v-if="sicherung" class="listenteil klein gedaempft"><Satz :text="$t('Ausführliche technische Meldungen zeigt auf dem Server :befehl.')"><template #befehl><code>./deploy.sh logs</code></template></Satz></p>
        </section>

        <Blatt v-if="aktion" :titel="$t('Sicherung vom :zeit', { zeit: aktion.zeit })" @schliessen="aktion = null">
            <template v-if="aktion.art === 'mehr'">
                <h3>{{ $t('Zurückspielen') }}</h3>
                <p class="klein gedaempft">{{ $t('Das ersetzt alle heutigen Daten und geht deshalb nur auf dem Server, im Ordner der Anwendung. Der jetzige Stand wird vorher gesichert.') }}</p>
                <code class="befehl">./deploy.sh restore {{ sicherung.ordner }}/{{ aktion.datei }}</code>
            </template>
            <form v-else class="stapel" @submit.prevent="loeschenSenden">
                <input type="email" autocomplete="username" :value="page.props.ich.email" hidden />
                <p class="gedaempft">{{ $t('Diese Sicherung lässt sich danach nicht wiederherstellen.') }}</p>
                <Feld v-model="loeschen.aktuell" :label="$t('Dein Passwort')" type="password" autocomplete="current-password" required :fehler="loeschen.errors.aktuell ?? loeschen.errors.datei" />
                <div class="reihe blattfuss">
                    <button type="button" class="knopf" @click="aktion = null">{{ $t('Abbrechen') }}</button>
                    <button class="knopf gefahr" :disabled="loeschen.processing">{{ $t('Endgültig löschen') }}</button>
                </div>
            </form>
        </Blatt>
    </div>
</template>
