<script>
// Bleibt erhalten, solange die Anwendung geöffnet ist, aber nur für dieselbe Person
let gemerkt = { person: null, auswahl: null };
</script>

<script setup>
import { Head, Link, usePage } from '@inertiajs/vue3';
import { computed, reactive, ref, watch } from 'vue';
import Feld from '../../Komponenten/Feld.vue';
import Symbol from '../../Komponenten/Symbol.vue';
import Vertragszeile from '../../Komponenten/Vertragszeile.vue';

const props = defineProps({ vertraege: Array, arten: Array, papierkorb: Number, paperless: Boolean });
const person = usePage().props.ich?.id;

const leer = { suche: '', status: 'aktuell', art: '', objekt: '', zustaendig: '', frist: 0, sichtbar: '', ohneDokument: false, pruefen: false, ohneBetrag: false };
const f = reactive({ ...leer, sortierung: 'frist', ...(gemerkt.person === person ? gemerkt.auswahl : null) });
watch(f, () => (gemerkt = { person, auswahl: { ...f } }));
const offen = ref(false);
const zuruecksetzen = () => Object.assign(f, leer);

const status = {
    aktuell: { titel: 'Läuft aktuell', passt: (v) => !v.archiv },
    offen: { titel: 'Kündigung offen', passt: (v) => ['geplant', 'verschickt'].includes(v.stand) },
    gekuendigt: { titel: 'Gekündigt', passt: (v) => v.stand === 'bestaetigt' && !v.archiv },
    beendet: { titel: 'Beendet', passt: (v) => v.archiv },
    alle: { titel: 'Alle', passt: () => true },
};
const fristen = { 30: 'in 30 Tagen', 90: 'in 3 Monaten', 365: 'in 12 Monaten' };
// Bei bestätigten Kündigungen und selbst endenden Verträgen ist das Datum kein Kündigungstag
const kuendbarIn = (v, tage) => v.tage !== null && v.tage <= tage && v.aktionen.some((a) => ['kuendigen', 'verschickt'].includes(a));

const vorhandeneArten = computed(() => props.arten.filter((a) => props.vertraege.some((v) => v.art === a.wert)));
const personen = computed(() => [...new Set(props.vertraege.map((v) => v.zustaendig).filter(Boolean))].sort((a, b) => a.localeCompare(b, 'de')));

const objekte = computed(() => [...new Set(props.vertraege.map((v) => v.objekt).filter(Boolean))].sort((a, b) => a.localeCompare(b, 'de')));

// Was im aufklappbaren Bereich gewählt ist, steht darunter zum einzelnen Entfernen
const aktiv = computed(() =>
    [
        f.objekt !== '' && ['objekt', f.objekt === false ? 'Ohne Objekt' : `Objekt: ${f.objekt}`],
        f.zustaendig !== '' && ['zustaendig', f.zustaendig === false ? 'Niemand zuständig' : `Zuständig: ${f.zustaendig}`],
        f.frist && ['frist', `Kündigen ${fristen[f.frist]}`],
        f.sichtbar && ['sichtbar', f.sichtbar === 'privat' ? 'Nur private' : 'Nur gemeinsame'],
        f.ohneDokument && ['ohneDokument', 'Ohne Dokument'],
        f.pruefen && ['pruefen', 'Frist ungeprüft'],
        f.ohneBetrag && ['ohneBetrag', 'Ohne Betrag'],
    ].filter(Boolean),
);
const gefiltert = computed(() => Object.keys(leer).some((k) => f[k] !== leer[k]));

const treffer = computed(() => {
    const worte = f.suche.toLocaleLowerCase('de').split(/\s+/).filter(Boolean);
    const liste = props.vertraege.filter((v) => {
        const text = [v.name, v.anbieter, v.artTitel, v.objekt, v.zustaendig].join(' ').toLocaleLowerCase('de');
        return (
            status[f.status].passt(v) &&
            (!f.art || v.art === f.art) &&
            (f.objekt === '' || (v.objekt ?? false) === f.objekt) &&
            (f.zustaendig === '' || (v.zustaendig ?? false) === f.zustaendig) &&
            (!f.frist || kuendbarIn(v, f.frist)) &&
            (!f.sichtbar || v.privat === (f.sichtbar === 'privat')) &&
            (!f.ohneDokument || v.ohneDokument) &&
            (!f.pruefen || v.pruefen) &&
            (!f.ohneBetrag || v.ohneBetrag) &&
            worte.every((w) => text.includes(w))
        );
    });
    // Nach Frist sortiert kommt die Liste schon vom Server
    if (f.sortierung === 'name') liste.sort((a, b) => a.name.localeCompare(b.name, 'de'));
    if (f.sortierung === 'preis') liste.sort((a, b) => b.monatCent - a.monatCent);
    return liste;
});
</script>

<template>
    <Head title="Verträge" />
    <div class="seitenkopf">
        <h1>Verträge</h1>
        <div class="reihe">
            <Link v-if="paperless" href="/vertraege/dokumente" class="knopf">Aus Paperless</Link>
            <Link href="/vertraege/neu" class="knopf haupt">Neuer Vertrag</Link>
        </div>
    </div>
    <template v-if="vertraege.length">
        <div class="filterleiste">
            <Feld v-model="f.suche" label="Suchen" type="search" placeholder="Name, Anbieter, Objekt oder Person" autocomplete="off" />
            <Feld v-model="f.status" label="Status">
                <option v-for="(s, wert) in status" :key="wert" :value="wert">{{ s.titel }}</option>
            </Feld>
            <Feld v-model="f.art" label="Vertragsart">
                <option value="">Alle Arten</option>
                <option v-for="a in vorhandeneArten" :key="a.wert" :value="a.wert">{{ a.titel }}</option>
            </Feld>
        </div>
        <div class="filterzeile">
            <button class="knopf" type="button" :aria-expanded="offen" aria-controls="weitere-filter" @click="offen = !offen"><Symbol name="filter" />Filter</button>
            <button v-for="[feld, text] in aktiv" :key="feld" class="knopf aktiv" type="button" :aria-label="`Filter entfernen: ${text}`" @click="f[feld] = leer[feld]">
                {{ text }}<Symbol name="weg" />
            </button>
            <button v-if="gefiltert" class="knopf" type="button" @click="zuruecksetzen">Zurücksetzen</button>
            <span class="treffer klein gedaempft" role="status">{{ treffer.length }} von {{ vertraege.length === 1 ? '1 Vertrag' : `${vertraege.length} Verträgen` }}</span>
        </div>
        <section v-show="offen" id="weitere-filter" class="karte" aria-label="Weitere Filter">
            <div class="filter">
                <Feld v-if="objekte.length || f.objekt !== ''" v-model="f.objekt" label="Objekt">
                    <option value="">Alle Objekte</option>
                    <option v-for="o in objekte" :key="o" :value="o">{{ o }}</option>
                    <option :value="false">Ohne Objekt</option>
                </Feld>
                <Feld v-model="f.zustaendig" label="Zuständig">
                    <option value="">Alle Personen</option>
                    <option v-for="p in personen" :key="p" :value="p">{{ p }}</option>
                    <option :value="false">Niemand</option>
                </Feld>
                <Feld v-model="f.frist" label="Kündigungstag">
                    <option :value="0">Egal wann</option>
                    <option v-for="(text, tage) in fristen" :key="tage" :value="Number(tage)">{{ text }}</option>
                </Feld>
                <Feld v-model="f.sichtbar" label="Sichtbarkeit">
                    <option value="">Alle</option>
                    <option value="gemeinsam">Gemeinsame</option>
                    <option value="privat">Private</option>
                </Feld>
                <Feld v-model="f.sortierung" label="Sortieren">
                    <option value="frist">Nächste Frist</option>
                    <option value="name">Name</option>
                    <option value="preis">Höchster Preis</option>
                </Feld>
            </div>
            <div class="reihe weit">
                <label v-if="paperless" class="haken"><input v-model="f.ohneDokument" type="checkbox" />Ohne Dokument</label>
                <label class="haken"><input v-model="f.pruefen" type="checkbox" />Frist ungeprüft</label>
                <label class="haken"><input v-model="f.ohneBetrag" type="checkbox" />Ohne Betrag</label>
            </div>
        </section>
    </template>
    <section class="karte liste">
        <Vertragszeile v-for="v in treffer" :key="v.id" :v="v" />
        <p v-if="!treffer.length" class="listenteil gedaempft">{{ vertraege.length ? 'Kein Vertrag passt zu dieser Auswahl.' : 'Noch keine Verträge eingetragen.' }}</p>
    </section>
    <div class="reihe weit">
        <a v-if="vertraege.length" href="/vertraege/tabelle" download>Alle als Tabelle herunterladen</a>
        <Link v-if="papierkorb" href="/vertraege/papierkorb">Papierkorb ({{ papierkorb }})</Link>
    </div>
</template>
