<script setup>
import { Head, Link, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import Feld from '../../Komponenten/Feld.vue';
import Iconwahl from '../../Komponenten/Iconwahl.vue';
import Seitenkopf from '../../Komponenten/Seitenkopf.vue';
import Symbol from '../../Komponenten/Symbol.vue';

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
// Ein Tippfehler soll sichtbar sein, auch wenn das Feld weiter oben liegt
const zumFehler = () => requestAnimationFrame(() => document.querySelector('[aria-invalid="true"], .fehler')?.scrollIntoView({ block: 'center' }));
const speichern = () => form[id ? 'put' : 'post'](id ? `/vertraege/${id}` : '/vertraege', { preserveScroll: true, onError: zumFehler });
</script>

<template>
    <Head :title="id ? $t('Vertrag bearbeiten') : $t('Neuer Vertrag')" />
    <form class="schmal" @submit.prevent="speichern">
        <Seitenkopf :titel="id ? $t('Vertrag bearbeiten') : $t('Neuer Vertrag')" />
        <p v-if="dokument" class="hinweis">{{ $t('Wird mit „:titel“ aus Paperless verknüpft.', { titel: dokument.titel }) }} <a :href="`/paperless/${dokument.id}/ansehen`" target="_blank" rel="noopener">{{ $t('Dokument ansehen') }}</a></p>

        <section class="karte">
            <fieldset class="arten">
                <legend><h2>{{ $t('Worum geht es?') }}</h2></legend>
                <label v-for="a in arten" :key="a.wert"><input v-model="form.art" type="radio" name="art" :value="a.wert" required @change="artGewaehlt" /><Symbol :name="a.wert" />{{ a.titel }}</label>
            </fieldset>
            <p v-if="form.errors.art" class="fehler">{{ form.errors.art }}</p>
        </section>

        <section class="karte liste">
            <div class="abschnitt">
                <h2>{{ $t('Vertrag') }}</h2>
                <div class="stapel">
                    <div class="paar">
                        <Feld v-model="form.name" :label="$t('Name')" required maxlength="150" :placeholder="$t('z. B. Privathaftpflicht')" :fehler="form.errors.name" />
                        <Feld v-model="form.anbieter" :label="$t('Anbieter')" maxlength="150" :fehler="form.errors.anbieter" />
                    </div>
                    <div class="paar">
                        <Feld v-model="form.betrag" :label="$t('Betrag in Euro')" inputmode="decimal" :placeholder="$t('12,99')" :fehler="form.errors.betrag" />
                        <Feld v-model="form.zahlung_monate" :label="$t('Zahlung')" :fehler="form.errors.zahlung_monate">
                            <option :value="1">{{ $t('monatlich') }}</option>
                            <option :value="3">{{ $t('vierteljährlich') }}</option>
                            <option :value="6">{{ $t('halbjährlich') }}</option>
                            <option :value="12">{{ $t('jährlich') }}</option>
                            <option :value="0">{{ $t('einmalig') }}</option>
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

            <div class="abschnitt" @input="vonHand ||= $event.target.type !== 'date'">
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
                            <option value="unbefristet">{{ $t('läuft unbefristet weiter') }}</option>
                            <option value="verlaengert">{{ $t('verlängert sich fest') }}</option>
                            <option value="endet">{{ $t('endet von selbst') }}</option>
                        </Feld>
                        <Feld v-if="form.danach === 'verlaengert'" v-model="form.verlaengerung_monate" :label="$t('Verlängerung in Monaten')" type="number" min="1" max="120" :fehler="form.errors.verlaengerung_monate" />
                    </div>
                    <div v-if="form.danach !== 'endet'" class="paar">
                        <Feld v-model="form.frist_wert" :label="$t('Kündigungsfrist')" type="number" min="0" max="365" :fehler="form.errors.frist_wert" />
                        <Feld v-model="form.frist_einheit" :label="$t('Einheit der Frist')" :fehler="form.errors.frist_einheit">
                            <option value="monate">{{ $t('Monate') }}</option>
                            <option value="wochen">{{ $t('Wochen') }}</option>
                            <option value="tage">{{ $t('Tage') }}</option>
                        </Feld>
                    </div>
                    <Feld v-if="form.danach === 'unbefristet'" v-model="form.stichtag" :label="$t('Kündigung möglich')" :fehler="form.errors.stichtag">
                        <option value="tag">{{ $t('zu jedem Tag') }}</option>
                        <option value="monat">{{ $t('nur zum Monatsende') }}</option>
                        <option value="quartal">{{ $t('nur zum Quartalsende') }}</option>
                        <option value="jahr">{{ $t('nur zum Jahresende') }}</option>
                    </Feld>
                    <Feld v-model="form.laufzeit_ende" :label="$t('Laufzeit endet am, falls bekannt')" type="date" min="1950-01-01" max="2099-12-31" :hilfe="$t('Steht das Datum im Vertrag oder auf der Rechnung, zählt es statt Beginn und Mindestlaufzeit.')" :fehler="form.errors.laufzeit_ende" />
                </div>
            </div>

            <div class="abschnitt">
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

            <div class="abschnitt">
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

        <div class="reihe aktionsleiste">
            <button class="knopf haupt" :disabled="form.processing">{{ $t('Speichern') }}</button>
            <Link :href="zurueck" class="knopf">{{ $t('Abbrechen') }}</Link>
        </div>
    </form>
</template>
