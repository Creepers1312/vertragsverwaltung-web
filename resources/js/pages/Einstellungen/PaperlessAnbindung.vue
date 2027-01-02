<script setup>
import { Head, Link, useForm } from '@inertiajs/vue3';
import { computed } from 'vue';
import Einstellungskopf from '../../Komponenten/Einstellungskopf.vue';
import Feld from '../../Komponenten/Feld.vue';
import Zeile from '../../Komponenten/Zeile.vue';
import { t } from '../../sprache';

const props = defineProps({ adresse: String, bekannt: Boolean, verbunden: Boolean, fehler: String, typen: Array, tags: Array, auswahl: Object, arten: Array });
const behalten = { preserveScroll: true };

const ziel = useForm({ adresse: props.adresse ?? '', gleiches: true });
const erkennung = useForm({ typen: [...props.auswahl.typen], tags: [...props.auswahl.tags], arten: { ...props.auswahl.arten } });

const abbrechen = (form, schliessen) => {
    form.reset();
    form.clearErrors();
    schliessen();
};
const adresseSpeichern = (schliessen) =>
    ziel.transform((d) => ({ ...d, gleiches: props.bekannt && d.gleiches })).put('/einstellungen/paperless/adresse', { ...behalten, onSuccess: () => { ziel.defaults({ adresse: props.adresse ?? '', gleiches: true }); abbrechen(ziel, schliessen); } });
const erkennungSpeichern = (schliessen) => erkennung.put('/einstellungen/paperless/erkennung', { ...behalten, onSuccess: () => { erkennung.defaults(); schliessen(); } });

const namen = (liste, nummern) => nummern.map((n) => liste.find((e) => e.id === n)?.name ?? t('Nr. :n', { n }));
const zeichen = computed(() => [...namen(props.typen, props.auswahl.typen), ...namen(props.tags, props.auswahl.tags)].join(', '));
const artenAnzahl = computed(() => Object.keys(props.auswahl.arten).length);
</script>

<template>
    <Head :title="$t('Paperless-Anbindung')" />
    <div class="schmal">
        <Einstellungskopf />
        <p class="gedaempft">{{ $t('Mit Paperless-ngx verknüpfst du Verträge mit euren eingescannten Dokumenten. Neue Dokumente legt die Anwendung dort ab, vorhandene ändert oder löscht sie nicht.') }}</p>
        <p v-if="fehler" class="fehler" role="alert">{{ fehler }}</p>

        <section class="karte liste">
            <Zeile :titel="$t('Adresse')" :hilfe="$t('Gilt für den ganzen Haushalt.')">
                {{ adresse || $t('Nicht eingerichtet') }}
                <template #formular="{ schliessen }">
                    <form class="stapel" @submit.prevent="adresseSpeichern(schliessen)">
                        <Feld v-model="ziel.adresse" :label="$t('Adresse von Paperless-ngx')" inputmode="url" maxlength="200" autocomplete="off" placeholder="http://192.168.1.10:8000" :hilfe="$t('So, wie du Paperless im Browser öffnest. Leer lassen, um die Anbindung auszuschalten.')" :fehler="ziel.errors.adresse" />
                        <template v-if="bekannt">
                            <label class="haken"><input v-model="ziel.gleiches" type="checkbox" />{{ $t('Es bleibt dasselbe Paperless') }}</label>
                            <p class="klein gedaempft">{{ ziel.gleiches ? $t('Verknüpfungen bleiben erhalten. Bei einer neuen Adresse trägt jede Person ihren Schlüssel neu ein.') : $t('Alle Verknüpfungen im Haushalt werden gelöst, auch an privaten Verträgen. Die Verträge selbst bleiben.') }}</p>
                        </template>
                        <div class="reihe">
                            <button class="knopf haupt" :disabled="ziel.processing">{{ $t('Speichern') }}</button>
                            <button type="button" class="knopf" @click="abbrechen(ziel, schliessen)">{{ $t('Abbrechen') }}</button>
                        </div>
                    </form>
                </template>
            </Zeile>
        </section>

        <p v-if="adresse && !verbunden">{{ $t('Woran Verträge zu erkennen sind, kannst du wählen, sobald dein eigener Zugang verbunden ist.') }} <Link href="/einstellungen/paperless">{{ $t('Zugang verbinden') }}</Link></p>
        <section v-if="verbunden && !fehler" class="karte liste">
            <Zeile :titel="$t('Woran erkennt man Verträge?')" :hilfe="$t('Solche Dokumente erscheinen unter „Noch nicht zugeordnet“.')">
                {{ zeichen || $t('Noch nichts ausgewählt') }}
                <template #formular="{ schliessen }">
                    <form class="stapel" @submit.prevent="erkennungSpeichern(schliessen)">
                        <fieldset v-if="typen.length" class="haekchen">
                            <legend>{{ $t('Dokumenttypen') }}</legend>
                            <label v-for="t in typen" :key="t.id" class="haken"><input v-model="erkennung.typen" type="checkbox" :value="t.id" />{{ t.name }}</label>
                        </fieldset>
                        <fieldset v-if="tags.length" class="haekchen">
                            <legend>{{ $t('Schlagwörter') }}</legend>
                            <label v-for="t in tags" :key="t.id" class="haken"><input v-model="erkennung.tags" type="checkbox" :value="t.id" />{{ t.name }}</label>
                        </fieldset>
                        <p v-if="!typen.length && !tags.length" class="gedaempft">{{ $t('In Paperless gibt es noch keine Dokumenttypen oder Schlagwörter, die du sehen darfst.') }}</p>
                        <p v-if="Object.keys(erkennung.errors).length" class="fehler">{{ $t('Diese Auswahl ist ungültig.') }}</p>
                        <div class="reihe">
                            <button class="knopf haupt" :disabled="erkennung.processing">{{ $t('Speichern') }}</button>
                            <button type="button" class="knopf" @click="abbrechen(erkennung, schliessen)">{{ $t('Abbrechen') }}</button>
                        </div>
                    </form>
                </template>
            </Zeile>
            <Zeile v-if="tags.length" :titel="$t('Vertragsart aus Schlagwörtern')" :hilfe="$t('Füllt die Art bei einem neuen Vertrag aus.')">
                {{ artenAnzahl === 0 ? $t('Keine Zuordnung') : artenAnzahl === 1 ? $t('1 Schlagwort zugeordnet') : $t(':anzahl Schlagwörter zugeordnet', { anzahl: artenAnzahl }) }}
                <template #formular="{ schliessen }">
                    <form class="stapel" @submit.prevent="erkennungSpeichern(schliessen)">
                        <div v-for="t in tags" :key="t.id" class="zuordnung">{{ t.name }}
                            <select v-model="erkennung.arten[t.id]" class="knopf" :aria-label="$t('Vertragsart für :name', { name: t.name })"><option :value="undefined">{{ $t('Keine') }}</option><option v-for="a in arten" :key="a.wert" :value="a.wert">{{ a.titel }}</option></select>
                        </div>
                        <div class="reihe">
                            <button class="knopf haupt" :disabled="erkennung.processing">{{ $t('Speichern') }}</button>
                            <button type="button" class="knopf" @click="abbrechen(erkennung, schliessen)">{{ $t('Abbrechen') }}</button>
                        </div>
                    </form>
                </template>
            </Zeile>
        </section>
    </div>
</template>
