<script>
// Angefangene Eingaben, damit „Zurück“ im Browser sie nicht verwirft. Sie bleiben nur im Speicher dieses Fensters.
let entwurf = null;
</script>

<script setup>
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import Feld from '../../Komponenten/Feld.vue';
import Iconwahl from '../../Komponenten/Iconwahl.vue';
import Schrittbalken from '../../Komponenten/Schrittbalken.vue';
import Seitenkopf from '../../Komponenten/Seitenkopf.vue';
import Symbol from '../../Komponenten/Symbol.vue';
import Symbolknopf from '../../Komponenten/Symbolknopf.vue';
import { t } from '../../sprache';

const props = defineProps({ vertrag: Object, dokument: Object, arten: Array, icons: Array, objekte: Array, personen: Array });
const leer = {
    name: '', art: '', objekt: '', anbieter: '', vertragsnummer: '', kundennummer: '', notizen: '', privat: false, zustaendig_id: null, icon_id: null,
    beginn: '', laufzeit_monate: '', laufzeit_ende: '', danach: '', verlaengerung_monate: '', frist_wert: '', frist_einheit: 'monate', stichtag: 'tag',
    betrag: '', zahlung_monate: 1, dokument: null,
};
const { id, meiner = true, hatDokumente = false, ...werte } = props.vertrag ?? {};
const form = useForm({ ...leer, ...Object.fromEntries(Object.entries(werte).map(([k, w]) => [k, w ?? leer[k]])) });
const zurueck = id ? `/vertraege/${id}` : props.dokument ? '/vertraege/dokumente' : '/vertraege';
const warPrivat = form.privat;

// Übliche Werte nur bei neuen Verträgen und nur, solange die Laufzeit nicht von Hand geändert wurde
const vonHand = ref(!!id);
const vorbelegt = computed(() => !vonHand.value && form.laufzeit_monate !== '');
const artGewaehlt = () => {
    if (vonHand.value) return;
    const { laufzeit_monate, danach, verlaengerung_monate, frist_wert, frist_einheit, stichtag } = { ...leer, ...props.arten.find((a) => a.wert === form.art).vorgaben };
    Object.assign(form, { laufzeit_monate, danach, verlaengerung_monate, frist_wert, frist_einheit, stichtag });
};
if (props.dokument) {
    const { id: dokument, titel, anbieter, art } = props.dokument;
    Object.assign(form, { dokument, name: titel.slice(0, 150), anbieter: (anbieter ?? '').slice(0, 150), art: art ?? '' });
    if (art) artGewaehlt();
}
// Vorhandene Objekte stehen zur Auswahl, damit sich keine doppelten ansammeln
const neuesObjekt = ref(!props.objekte.length);
const objektwahl = computed({
    get: () => (neuesObjekt.value ? null : form.objekt),
    set: (wert) => {
        neuesObjekt.value = wert === null;
        form.objekt = wert ?? '';
    },
});

const zahlungen = { 1: t('monatlich'), 3: t('vierteljährlich'), 6: t('halbjährlich'), 12: t('jährlich'), 0: t('einmalig') };
const danach = { unbefristet: t('läuft unbefristet weiter'), verlaengert: t('verlängert sich fest'), endet: t('endet von selbst') };
const einheiten = { monate: t('Monate'), wochen: t('Wochen'), tage: t('Tage') };
const stichtage = { tag: t('zu jedem Tag'), monat: t('nur zum Monatsende'), quartal: t('nur zum Quartalsende'), jahr: t('nur zum Jahresende') };

// Ein neuer Vertrag entsteht Schritt für Schritt, der Schritt steht in der Adresse. Beim Bearbeiten (Schritt 0) steht alles auf einer Seite.
const schritte = [t('Vertragsart'), t('Vertrag'), t('Laufzeit'), t('Weiteres'), t('Prüfen')];
const felder = [['art'], ['name', 'anbieter', 'betrag', 'zahlung_monate', 'icon_id', 'objekt'],
    ['beginn', 'laufzeit_monate', 'laufzeit_ende', 'danach', 'verlaengerung_monate', 'frist_wert', 'frist_einheit', 'stichtag'],
    ['privat', 'zustaendig_id', 'vertragsnummer', 'kundennummer', 'notizen']];
const seite = usePage();
const person = seite.props.ich?.id;
const adresse = () => new URL(seite.url, location.origin);
const formular = ref(null);
const erreichbar = (n) => n === 1 || (form.art !== '' && (n === 2 || form.name.trim() !== ''));
const schritt = computed(() => {
    if (id) return 0;
    let n = Math.min(Math.max(Math.trunc(Number(adresse().searchParams.get('schritt'))) || 1, 1), schritte.length);
    while (!erreichbar(n)) n--;
    return n;
});
const zeigt = (n) => !!id || schritt.value === n;
const oeffnen = (n, art = 'push') => {
    const ziel = adresse();
    ziel.searchParams.set('schritt', n);
    router[art]({ url: ziel.pathname + ziel.search, preserveState: true, preserveScroll: art === 'replace' });
};
// Vorwärts nur, wenn der jetzige Schritt stimmt. Endgültig prüft der Server beim Speichern.
const wechseln = (n) => {
    if (n > schritt.value) {
        if (!formular.value.reportValidity()) return;
        form.clearErrors('betrag');
        if (!/^((\d{1,7}|\d{1,3}(\.\d{3})+)(,\d{1,2})?|\d{1,7}\.\d{1,2})?$/.test(form.betrag.replace(/[\s€]/g, ''))) {
            form.setError('betrag', t('Bitte einen Betrag wie 12,99 angeben.'));
            return zumFehler();
        }
    }
    oeffnen(n);
};
if (!id) {
    const offen = adresse().searchParams.has('schritt') && entwurf?.person === person && entwurf.werte.dokument === form.dokument ? entwurf : null;
    entwurf = null;
    if (offen) {
        Object.assign(form, offen.werte);
        vonHand.value = offen.vonHand;
        neuesObjekt.value = offen.neuesObjekt;
    }
    // Nach dem Neuladen sind die Eingaben weg, dann passt auch der Schritt in der Adresse nicht mehr
    onMounted(() => Number(adresse().searchParams.get('schritt')) === schritt.value || oeffnen(schritt.value, 'replace'));
    // Ist der Vertrag gespeichert, darf „Zurück“ ihn nicht ein zweites Mal anbieten
    onBeforeUnmount(() => (entwurf = form.processing ? null : { person, werte: form.data(), vonHand: vonHand.value, neuesObjekt: neuesObjekt.value }));
    // Vorleseprogramme und Tastatur machen beim neuen Schritt weiter
    watch(schritt, () => nextTick(() => formular.value?.querySelector('section')?.focus({ preventScroll: true })));
}

const datum = (tag) => tag && new Date(`${tag}T12:00`).toLocaleDateString(document.documentElement.lang === 'de' ? 'de-DE' : 'en-GB', { dateStyle: 'medium' });
const frist = () => {
    if (form.danach === 'endet' || form.frist_wert === '') return '';
    const einzahl = { monate: t('Monat'), wochen: t('Woche'), tage: t('Tag') };
    return `${form.frist_wert} ${(Number(form.frist_wert) === 1 ? einzahl : einheiten)[form.frist_einheit]}`;
};
// Was für Kosten und Frist zählt, steht auch leer da, alles andere nur ausgefüllt
const angaben = computed(() => [
    [[t('Vertragsart'), props.arten.find((a) => a.wert === form.art)?.titel]],
    [[t('Name'), form.name], [t('Anbieter'), form.anbieter], [t('Betrag in Euro'), form.betrag && `${form.betrag}, ${zahlungen[form.zahlung_monate]}`, true],
        [t('Icon'), props.icons.find((i) => i.id === form.icon_id)?.name], [t('Objekt'), form.objekt]],
    [[t('Vertragsbeginn'), datum(form.beginn), !form.laufzeit_ende], [t('Laufzeit endet am'), datum(form.laufzeit_ende)], [t('Mindestlaufzeit in Monaten'), form.laufzeit_monate, !form.laufzeit_ende],
        [t('Danach'), danach[form.danach], true], [t('Verlängerung in Monaten'), form.danach === 'verlaengert' ? form.verlaengerung_monate : '', form.danach === 'verlaengert'],
        [t('Kündigungsfrist'), frist(), form.danach !== 'endet'], [t('Kündigung möglich'), form.danach === 'unbefristet' ? stichtage[form.stichtag] : '']],
    [[t('Sichtbar für'), form.privat ? t('Nur ich') : t('Alle im Haushalt')], [t('Zuständig'), form.privat ? '' : props.personen.find((p) => p.id === form.zustaendig_id)?.name],
        [t('Vertragsnummer'), form.vertragsnummer], [t('Kundennummer'), form.kundennummer], [t('Notizen'), form.notizen]],
].map((zeilen) => zeilen.filter(([, wert, immer]) => immer || (wert ?? '') !== '')));

// Ein Tippfehler soll sichtbar sein, auch wenn das Feld weiter oben oder in einem früheren Schritt liegt
const zumFehler = () => requestAnimationFrame(() => document.querySelector('[aria-invalid="true"], .fehler')?.scrollIntoView({ block: 'center' }));
const beiFehler = (fehler) => {
    const n = id ? -1 : felder.findIndex((namen) => namen.some((name) => fehler[name]));
    if (n >= 0) oeffnen(n + 1);
    zumFehler();
};
const speichern = () => form[id ? 'put' : 'post'](id ? `/vertraege/${id}` : '/vertraege', { preserveScroll: true, onError: beiFehler });
const abschicken = () => (id || schritt.value === schritte.length ? speichern() : wechseln(schritt.value + 1));
</script>

<template>
    <Head :title="id ? $t('Vertrag bearbeiten') : $t('Neuer Vertrag')" />
    <form ref="formular" class="schmal" @submit.prevent="abschicken">
        <Seitenkopf :titel="id ? $t('Vertrag bearbeiten') : $t('Neuer Vertrag')">
            <template v-if="!id" #unten><Schrittbalken :model-value="schritt" :schritte="schritte" :erreichbar="erreichbar" @update:model-value="wechseln" /></template>
        </Seitenkopf>
        <p v-if="dokument" class="hinweis">{{ $t('Wird mit „:titel“ aus Paperless verknüpft.', { titel: dokument.titel }) }} <a :href="`/paperless/${dokument.id}/ansehen`" target="_blank" rel="noopener">{{ $t('Dokument ansehen') }}</a></p>

        <section v-if="zeigt(1)" class="karte" tabindex="-1">
            <fieldset class="arten">
                <legend><h2>{{ $t('Worum geht es?') }}</h2></legend>
                <label v-for="a in arten" :key="a.wert"><input v-model="form.art" type="radio" name="art" :value="a.wert" required @change="artGewaehlt" /><Symbol :name="a.wert" />{{ a.titel }}</label>
            </fieldset>
            <p v-if="form.errors.art" class="fehler">{{ form.errors.art }}</p>
        </section>

        <section v-if="id || (schritt > 1 && schritt < 5)" :key="schritt" class="karte liste" tabindex="-1">
            <div v-if="zeigt(2)" class="abschnitt">
                <h2>{{ $t('Vertrag') }}</h2>
                <div class="stapel">
                    <div class="paar">
                        <Feld v-model="form.name" :label="$t('Name')" required maxlength="150" :placeholder="$t('z. B. Privathaftpflicht')" :fehler="form.errors.name" />
                        <Feld v-model="form.anbieter" :label="$t('Anbieter')" maxlength="150" :fehler="form.errors.anbieter" />
                    </div>
                    <div class="paar">
                        <Feld v-model="form.betrag" :label="$t('Betrag in Euro')" inputmode="decimal" :placeholder="$t('12,99')" :fehler="form.errors.betrag" />
                        <Feld v-model="form.zahlung_monate" :label="$t('Zahlung')" :fehler="form.errors.zahlung_monate">
                            <option v-for="n in [1, 3, 6, 12, 0]" :key="n" :value="n">{{ zahlungen[n] }}</option>
                        </Feld>
                    </div>
                    <Iconwahl v-model="form.icon_id" :icons="icons" :art="form.art" :fehler="form.errors.icon_id" />
                    <div class="paar breit">
                        <Feld v-if="objekte.length" v-model="objektwahl" :label="$t('Objekt')" :hilfe="$t('Wofür der Vertrag da ist. Freiwillig.')" :fehler="neuesObjekt ? undefined : form.errors.objekt">
                            <option value="">{{ $t('Kein Objekt') }}</option>
                            <option v-for="o in objekte" :key="o" :value="o">{{ o }}</option>
                            <option :value="null">{{ $t('Neues Objekt …') }}</option>
                        </Feld>
                        <Feld v-if="neuesObjekt" v-model="form.objekt" :label="objekte.length ? $t('Name des Objekts') : $t('Objekt')" maxlength="60" :placeholder="$t('z. B. Auto oder Wohnung')" autocomplete="off" :hilfe="objekte.length ? undefined : $t('Wofür der Vertrag da ist. Freiwillig.')" :fehler="form.errors.objekt" />
                    </div>
                </div>
            </div>

            <div v-if="zeigt(3)" class="abschnitt" @input="vonHand ||= $event.target.type !== 'date'">
                <div>
                    <h2>{{ $t('Laufzeit und Frist') }}</h2>
                    <p class="klein gedaempft">{{ $t('Daraus entsteht der letzte Kündigungstag.') }}</p>
                </div>
                <div class="stapel">
                    <p v-if="vorbelegt" class="hinweis klein" role="status">{{ $t('Mit üblichen Werten vorbelegt. Vergleiche sie mit deinem Vertrag.') }}</p>
                    <div class="paar">
                        <Feld v-model="form.beginn" :label="$t('Vertragsbeginn')" type="date" min="1950-01-01" max="2099-12-31" :fehler="form.errors.beginn" />
                        <Feld v-model="form.laufzeit_monate" :label="$t('Mindestlaufzeit in Monaten')" type="number" min="0" max="600" :hilfe="$t('0, wenn es keine gibt')" :fehler="form.errors.laufzeit_monate" />
                    </div>
                    <div class="paar breit">
                        <Feld v-model="form.danach" :label="$t('Danach')" :fehler="form.errors.danach">
                            <option value="">{{ $t('Weiß ich noch nicht') }}</option>
                            <option v-for="(text, wert) in danach" :key="wert" :value="wert">{{ text }}</option>
                        </Feld>
                        <Feld v-if="form.danach === 'verlaengert'" v-model="form.verlaengerung_monate" :label="$t('Verlängerung in Monaten')" type="number" min="1" max="120" :fehler="form.errors.verlaengerung_monate" />
                    </div>
                    <div v-if="form.danach !== 'endet'" class="paar">
                        <Feld v-model="form.frist_wert" :label="$t('Kündigungsfrist')" type="number" min="0" max="365" :fehler="form.errors.frist_wert" />
                        <Feld v-model="form.frist_einheit" :label="$t('Einheit der Frist')" :fehler="form.errors.frist_einheit">
                            <option v-for="(text, wert) in einheiten" :key="wert" :value="wert">{{ text }}</option>
                        </Feld>
                    </div>
                    <Feld v-if="form.danach === 'unbefristet'" v-model="form.stichtag" :label="$t('Kündigung möglich')" :fehler="form.errors.stichtag">
                        <option v-for="(text, wert) in stichtage" :key="wert" :value="wert">{{ text }}</option>
                    </Feld>
                    <Feld v-model="form.laufzeit_ende" :label="$t('Laufzeit endet am, falls bekannt')" type="date" min="1950-01-01" max="2099-12-31" :hilfe="$t('Steht das Datum im Vertrag oder auf der Rechnung, zählt es statt Beginn und Mindestlaufzeit.')" :fehler="form.errors.laufzeit_ende" />
                </div>
            </div>

            <div v-if="zeigt(4)" class="abschnitt">
                <h2>{{ $t('Personen') }}</h2>
                <div class="stapel">
                    <div class="paar breit">
                        <Feld v-model="form.privat" :label="$t('Wer darf den Vertrag sehen?')" :disabled="!meiner" :hilfe="meiner ? undefined : $t('Das ändert nur die Person, die ihn angelegt hat.')" :fehler="form.errors.privat">
                            <option :value="false">{{ $t('Alle im Haushalt') }}</option>
                            <option :value="true">{{ $t('Nur ich') }}</option>
                        </Feld>
                        <Feld v-if="!form.privat" v-model="form.zustaendig_id" :label="$t('Wer kümmert sich darum?')" :fehler="form.errors.zustaendig_id">
                            <option :value="null">{{ $t('Niemand Bestimmtes') }}</option>
                            <option v-for="p in personen" :key="p.id" :value="p.id">{{ p.name }}</option>
                        </Feld>
                    </div>
                    <p v-if="!form.privat && (dokument || (hatDokumente && warPrivat))" class="klein gedaempft">{{ $t('Alle im Haushalt können die verknüpften Dokumente dann hier ansehen, auch wenn sie in Paperless keinen Zugriff darauf haben.') }}</p>
                </div>
            </div>

            <div v-if="zeigt(4)" class="abschnitt">
                <h2>{{ $t('Weitere Angaben') }}</h2>
                <div class="stapel">
                    <div class="paar">
                        <Feld v-model="form.vertragsnummer" :label="$t('Vertragsnummer')" maxlength="100" autocomplete="off" :fehler="form.errors.vertragsnummer" />
                        <Feld v-model="form.kundennummer" :label="$t('Kundennummer')" maxlength="100" autocomplete="off" :fehler="form.errors.kundennummer" />
                    </div>
                    <Feld v-model="form.notizen" :label="$t('Notizen')" mehrzeilig maxlength="5000" :fehler="form.errors.notizen" />
                </div>
            </div>
        </section>

        <section v-if="schritt === 5" class="karte liste" tabindex="-1">
            <div class="abschnitt knapp">
                <h2>{{ $t('Stimmt alles?') }}</h2>
                <p class="klein gedaempft">{{ $t('Was noch fehlt, kannst du auch später nachtragen.') }}</p>
            </div>
            <div v-for="(zeilen, i) in angaben" :key="i" class="pruefteil">
                <h3>{{ schritte[i] }}</h3>
                <dl>
                    <div v-for="[titel, wert] in zeilen" :key="titel">
                        <dt>{{ titel }}</dt>
                        <dd :class="{ gedaempft: (wert ?? '') === '' }">{{ (wert ?? '') === '' ? $t('fehlt noch') : wert }}</dd>
                    </div>
                </dl>
                <Symbolknopf name="bearbeiten" :label="$t(':titel ändern', { titel: schritte[i] })" @click="oeffnen(i + 1)" />
            </div>
        </section>

        <div class="reihe aktionsleiste">
            <!-- Ein Doppelklick auf „Weiter“ soll keinen Schritt überspringen und nicht gleich speichern -->
            <button class="knopf haupt" :disabled="form.processing" @click="$event.detail > 1 && $event.preventDefault()">{{ id || schritt === 5 ? $t('Speichern') : $t('Weiter') }}</button>
            <button v-if="schritt > 1" type="button" class="knopf" :disabled="form.processing" @click="wechseln(schritt - 1)">{{ $t('Zurück') }}</button>
            <Link :href="zurueck" class="knopf">{{ $t('Abbrechen') }}</Link>
        </div>
    </form>
</template>
