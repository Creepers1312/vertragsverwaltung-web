<script>
// Bleibt erhalten, solange die Anwendung geöffnet ist, aber nur für dieselbe Person
let gemerkt = { person: null, auswahl: null };
</script>

<script setup>
import { Head, Link, usePage } from '@inertiajs/vue3';
import { computed, reactive, ref, watch } from 'vue';
import Blatt from '../../Komponenten/Blatt.vue';
import Feld from '../../Komponenten/Feld.vue';
import Hauptfilter from '../../Komponenten/Hauptfilter.vue';
import NeuerVertrag from '../../Komponenten/NeuerVertrag.vue';
import Seitenkopf from '../../Komponenten/Seitenkopf.vue';
import Symbol from '../../Komponenten/Symbol.vue';
import Symbolknopf from '../../Komponenten/Symbolknopf.vue';
import Vertragszeile from '../../Komponenten/Vertragszeile.vue';
import { mobil } from '../../mobil';
import { t } from '../../sprache';

const props = defineProps({ vertraege: Array, arten: Array, papierkorb: Number, paperless: Boolean });
const { ich, sprache } = usePage().props;
const person = ich?.id;

const leer = { suche: '', status: 'aktuell', art: '', objekt: '', zustaendig: '', frist: 0, sichtbar: '', ohneDokument: false, pruefen: false, ohneBetrag: false };
const f = reactive({ ...leer, sortierung: 'frist', ...(gemerkt.person === person ? gemerkt.auswahl : null) });
watch(f, () => (gemerkt = { person, auswahl: { ...f } }));
const offen = ref(false);
const mehr = ref(false);
const zuruecksetzen = () => Object.assign(f, leer);

const status = {
    aktuell: { titel: t('Läuft aktuell'), passt: (v) => !v.archiv },
    offen: { titel: t('Kündigung offen'), passt: (v) => ['geplant', 'verschickt'].includes(v.stand) },
    gekuendigt: { titel: t('Gekündigt'), passt: (v) => v.stand === 'bestaetigt' && !v.archiv },
    beendet: { titel: t('Beendet'), passt: (v) => v.archiv },
    alle: { titel: t('Alle'), passt: () => true },
};
const fristen = { 30: 'in 30 Tagen', 90: 'in 3 Monaten', 365: 'in 12 Monaten' };
// Bei bestätigten Kündigungen und selbst endenden Verträgen ist das Datum kein Kündigungstag
const kuendbarIn = (v, tage) => v.tage !== null && v.tage <= tage && v.aktionen.some((a) => ['kuendigen', 'verschickt'].includes(a));

const vorhandeneArten = computed(() => props.arten.filter((a) => props.vertraege.some((v) => v.art === a.wert)));
const personen = computed(() => [...new Set(props.vertraege.map((v) => v.zustaendig).filter(Boolean))].sort((a, b) => a.localeCompare(b, sprache)));

const objekte = computed(() => [...new Set(props.vertraege.map((v) => v.objekt).filter(Boolean))].sort((a, b) => a.localeCompare(b, sprache)));

// Was im aufklappbaren Bereich gewählt ist, steht darunter zum einzelnen Entfernen
const aktiv = computed(() =>
    [
        // Am Computer stehen diese beiden sichtbar neben der Suche
        mobil.value && f.status !== leer.status && ['status', status[f.status].titel],
        mobil.value && f.art && ['art', props.arten.find((a) => a.wert === f.art)?.titel],
        f.objekt !== '' && ['objekt', f.objekt === false ? t('Ohne Objekt') : t('Objekt: :objekt', { objekt: f.objekt })],
        f.zustaendig !== '' && ['zustaendig', f.zustaendig === false ? t('Niemand zuständig') : t('Zuständig: :zustaendig', { zustaendig: f.zustaendig })],
        f.frist && ['frist', t('Kündigen :frist', { frist: fristen[f.frist] })],
        f.sichtbar && ['sichtbar', f.sichtbar === 'privat' ? t('Nur private') : t('Nur gemeinsame')],
        f.ohneDokument && ['ohneDokument', t('Ohne Dokument')],
        f.pruefen && ['pruefen', t('Frist ungeprüft')],
        f.ohneBetrag && ['ohneBetrag', t('Ohne Betrag')],
    ].filter(Boolean),
);
const gefiltert = computed(() => Object.keys(leer).some((k) => f[k] !== leer[k]));

const treffer = computed(() => {
    const worte = f.suche.toLocaleLowerCase(sprache).split(/\s+/).filter(Boolean);
    const liste = props.vertraege.filter((v) => {
        const text = [v.name, v.anbieter, v.artTitel, v.objekt, v.zustaendig].join(' ').toLocaleLowerCase(sprache);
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
    if (f.sortierung === 'name') liste.sort((a, b) => a.name.localeCompare(b.name, sprache));
    if (f.sortierung === 'preis') liste.sort((a, b) => b.monatCent - a.monatCent);
    return liste;
});
</script>

<template>
    <Head :title="$t('Verträge')" />
    <Seitenkopf :titel="$t('Verträge')">
        <div class="reihe">
            <NeuerVertrag />
            <Symbolknopf name="mehr" :label="$t('Weitere Funktionen')" aria-haspopup="dialog" @click="mehr = true" />
        </div>
        <template v-if="vertraege.length" #unten>
            <div class="filterleiste">
                <Feld v-model="f.suche" :label="$t('Suchen')" type="search" :placeholder="mobil ? $t('Verträge suchen') : $t('Name, Anbieter, Objekt oder Person')" autocomplete="off" />
                <button v-if="mobil" class="knopf" type="button" aria-haspopup="dialog" @click="offen = true"><Symbol name="filter" />{{ $t('Filter') }}<span v-if="aktiv.length" class="marke">{{ aktiv.length }}</span></button>
                <Hauptfilter v-else v-model:status="f.status" v-model:art="f.art" :stati="status" :arten="vorhandeneArten" />
            </div>
        </template>
    </Seitenkopf>
    <template v-if="vertraege.length">
        <div class="filterzeile">
            <button v-if="!mobil" class="knopf" type="button" :aria-expanded="offen" aria-controls="weitere-filter" @click="offen = !offen"><Symbol name="filter" />{{ $t('Filter') }}</button>
            <button v-for="[feld, text] in aktiv" :key="feld" class="knopf aktiv" type="button" :aria-label="$t('Filter entfernen: :text', { text })" @click="f[feld] = leer[feld]">
                {{ text }}<Symbol name="weg" />
            </button>
            <button v-if="gefiltert" class="knopf" type="button" @click="zuruecksetzen">{{ $t('Zurücksetzen') }}</button>
            <span class="treffer klein gedaempft" role="status">{{ vertraege.length === 1 ? $t(':treffer von 1 Vertrag', { treffer: treffer.length }) : $t(':treffer von :anzahl Verträgen', { treffer: treffer.length, anzahl: vertraege.length }) }}</span>
        </div>
        <!-- Am Computer klappt der Bereich auf, am Smartphone kommen alle Filter von unten herein -->
        <component :is="mobil ? Blatt : 'section'" v-if="offen" id="weitere-filter" :class="{ karte: !mobil }" :titel="mobil ? $t('Filter') : undefined" :aria-label="mobil ? $t('Filter') : $t('Weitere Filter')" v-on="mobil ? { schliessen: () => (offen = false) } : {}">
            <div class="filter">
                <Hauptfilter v-if="mobil" v-model:status="f.status" v-model:art="f.art" :stati="status" :arten="vorhandeneArten" />
                <Feld v-if="objekte.length || f.objekt !== ''" v-model="f.objekt" :label="$t('Objekt')">
                    <option value="">{{ $t('Alle Objekte') }}</option>
                    <option v-for="o in objekte" :key="o" :value="o">{{ o }}</option>
                    <option :value="false">{{ $t('Ohne Objekt') }}</option>
                </Feld>
                <Feld v-model="f.zustaendig" :label="$t('Zuständig')">
                    <option value="">{{ $t('Alle Personen') }}</option>
                    <option v-for="p in personen" :key="p" :value="p">{{ p }}</option>
                    <option :value="false">{{ $t('Niemand') }}</option>
                </Feld>
                <Feld v-model="f.frist" :label="$t('Kündigungstag')">
                    <option :value="0">{{ $t('Egal wann') }}</option>
                    <option v-for="(text, tage) in fristen" :key="tage" :value="Number(tage)">{{ text }}</option>
                </Feld>
                <Feld v-model="f.sichtbar" :label="$t('Sichtbarkeit')">
                    <option value="">{{ $t('Alle') }}</option>
                    <option value="gemeinsam">{{ $t('Gemeinsame') }}</option>
                    <option value="privat">{{ $t('Private') }}</option>
                </Feld>
                <Feld v-model="f.sortierung" :label="$t('Sortieren')">
                    <option value="frist">{{ $t('Nächste Frist') }}</option>
                    <option value="name">{{ $t('Name') }}</option>
                    <option value="preis">{{ $t('Höchster Preis') }}</option>
                </Feld>
            </div>
            <div class="reihe weit">
                <label v-if="paperless" class="haken"><input v-model="f.ohneDokument" type="checkbox" />{{ $t('Ohne Dokument') }}</label>
                <label class="haken"><input v-model="f.pruefen" type="checkbox" />{{ $t('Frist ungeprüft') }}</label>
                <label class="haken"><input v-model="f.ohneBetrag" type="checkbox" />{{ $t('Ohne Betrag') }}</label>
            </div>
            <div v-if="mobil" class="reihe blattfuss">
                <button v-if="gefiltert" class="knopf" type="button" @click="zuruecksetzen">{{ $t('Zurücksetzen') }}</button>
                <button class="knopf haupt" type="button" @click="offen = false">{{ treffer.length === 1 ? $t('1 Vertrag anzeigen') : $t(':anzahl Verträge anzeigen', { anzahl: treffer.length }) }}</button>
            </div>
        </component>
    </template>
    <section class="karte liste">
        <div v-if="treffer.length" class="vertrag spalten" aria-hidden="true"><span></span><div>{{ $t('Vertrag') }}</div><div class="zahl">{{ $t('Im Monat') }}</div><div>{{ $t('Frist') }}</div><div>{{ $t('Status') }}</div><span></span></div>
        <Vertragszeile v-for="v in treffer" :key="v.id" :v="v" />
        <p v-if="!treffer.length" class="listenteil gedaempft">{{ vertraege.length ? $t('Kein Vertrag passt zu dieser Auswahl.') : $t('Noch keine Verträge eingetragen.') }}</p>
    </section>
    <Blatt v-if="mehr" :titel="$t('Verträge')" @schliessen="mehr = false">
        <div class="funktionen">
            <Link v-if="paperless" href="/vertraege/dokumente"><Symbol name="vertrag" />{{ $t('Dokumente aus Paperless') }}</Link>
            <Link href="/vertraege/icons"><Symbol name="bild" />{{ $t('Icons verwalten') }}</Link>
            <a v-if="vertraege.length" href="/vertraege/tabelle" download @click="mehr = false"><Symbol name="herunterladen" />{{ $t('Alle als Tabelle herunterladen') }}</a>
            <Link v-if="papierkorb" href="/vertraege/papierkorb"><Symbol name="loeschen" />{{ $t('Papierkorb (:papierkorb)', { papierkorb }) }}</Link>
        </div>
    </Blatt>
</template>
