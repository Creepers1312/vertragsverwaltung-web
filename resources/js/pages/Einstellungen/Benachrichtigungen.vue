<script setup>
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import Einstellungskopf from '../../Komponenten/Einstellungskopf.vue';
import Feld from '../../Komponenten/Feld.vue';
import Zeile from '../../Komponenten/Zeile.vue';
import { t } from '../../sprache';

const props = defineProps({ erinnerung: Object, stufen: Array, stunden: Array, mailAktiv: Boolean });
const page = usePage();
const behalten = { preserveScroll: true };
const tageText = (n) => (n === 1 ? t('1 Tag') : t(':n Tage', { n }));

const fristen = useForm({ tage: [...props.erinnerung.tage] });
const fristenSchliessen = (schliessen) => {
    fristen.defaults({ tage: [...props.erinnerung.tage] });
    fristen.reset();
    fristen.clearErrors();
    schliessen();
};
const speichern = (angabe) => router.put('/einstellungen/erinnerungen', angabe, behalten);
</script>

<template>
    <Head :title="$t('Benachrichtigungen')" />
    <div class="schmal">
        <Einstellungskopf />

        <section class="karte liste">
            <div class="listenkopf">
                <div>
                    <h2>{{ $t('Deine Erinnerungen') }}</h2>
                    <p class="klein gedaempft">{{ $t('Höchstens eine E-Mail am Tag an :email. Sie betrifft deine privaten Verträge und die, um die du dich kümmerst. Ist niemand zuständig, bekommen sie alle.', { email: page.props.ich.email }) }}</p>
                </div>
            </div>
            <p v-if="!mailAktiv" class="fehler listenteil">
                {{ $t('Es ist kein Mailserver eingestellt, deshalb kommt nichts an.') }}
                <Link v-if="page.props.haushalt.betreibt" href="/einstellungen/mailserver">{{ $t('Mailserver eintragen') }}</Link>
            </p>
            <Zeile :titel="$t('Vor einer Frist')" :hilfe="$t('Damit du rechtzeitig entscheidest.')">
                <template v-if="erinnerung.tage.length">{{ $t(':tage vorher', { tage: erinnerung.tage.map(tageText).join(', ') }) }}</template>
                <template v-else>{{ $t('Ausgeschaltet') }}</template>
                <template #formular="{ schliessen }">
                    <form class="stapel" @submit.prevent="fristen.put('/einstellungen/erinnerungen', { ...behalten, onSuccess: () => fristenSchliessen(schliessen) })">
                        <fieldset class="haekchen">
                            <legend class="klein gedaempft">{{ $t('Ohne Auswahl bekommst du vor Fristen keine E-Mails.') }}</legend>
                            <label v-for="n in stufen" :key="n" class="haken"><input v-model="fristen.tage" type="checkbox" :value="n" />{{ tageText(n) }}</label>
                        </fieldset>
                        <p v-if="Object.keys(fristen.errors).length" class="fehler">{{ $t('Diese Auswahl gibt es nicht.') }}</p>
                        <div class="reihe">
                            <button class="knopf haupt" :disabled="fristen.processing">{{ $t('Speichern') }}</button>
                            <button type="button" class="knopf" @click="fristenSchliessen(schliessen)">{{ $t('Abbrechen') }}</button>
                        </div>
                    </form>
                </template>
            </Zeile>
            <Zeile :titel="$t('Bei laufenden Kündigungen')" :hilfe="$t('Wenn der letzte Tag zum Verschicken vorbei ist, und alle zwei Wochen, solange die Bestätigung fehlt.')">
                <div class="auswahl" role="group" :aria-label="$t('Bei laufenden Kündigungen')">
                    <button type="button" :aria-pressed="erinnerung.kuendigung" @click="speichern({ kuendigung: true })">{{ $t('An') }}</button>
                    <button type="button" :aria-pressed="!erinnerung.kuendigung" @click="speichern({ kuendigung: false })">{{ $t('Aus') }}</button>
                </div>
            </Zeile>
            <Zeile :titel="$t('Uhrzeit')" :hilfe="$t('Ab dann kommt die E-Mail des Tages.')">
                <select class="knopf" :aria-label="$t('Uhrzeit')" :value="erinnerung.stunde" @change="speichern({ stunde: Number($event.target.value) })">
                    <option v-for="n in stunden" :key="n" :value="n">{{ $t(':n Uhr', { n }) }}</option>
                </select>
            </Zeile>
        </section>
    </div>
</template>
