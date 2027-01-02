<script setup>
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import { nextTick, ref } from 'vue';
import Blatt from '../../Komponenten/Blatt.vue';
import Einstellungskopf from '../../Komponenten/Einstellungskopf.vue';
import Feld from '../../Komponenten/Feld.vue';
import Rueckfrage from '../../Komponenten/Rueckfrage.vue';
import Symbolknopf from '../../Komponenten/Symbolknopf.vue';
import Zeile from '../../Komponenten/Zeile.vue';
import { t } from '../../sprache';

const props = defineProps({ personen: Array, einladungen: Array, einladungslink: String, mailAktiv: Boolean });
const page = usePage();
const behalten = { preserveScroll: true };
const rollen = { verwalter: t('Verwalter'), mitglied: t('Mitglied') };
// Der letzte Verwalter lässt sich weder herabstufen noch entfernen, also gar nicht erst anbieten
const letzter = (p) => p.rolle === 'verwalter' && props.personen.filter((x) => x.rolle === 'verwalter').length === 1;

const haushalt = useForm({ name: page.props.haushalt.name });
const nameAbbrechen = (schliessen) => {
    haushalt.reset();
    haushalt.clearErrors();
    schliessen();
};
const nameSpeichern = (schliessen) => haushalt.put('/haushalt', { ...behalten, onSuccess: () => { haushalt.defaults(); schliessen(); } });

const einladung = useForm({ email: '', rolle: 'mitglied' });
const einladen = ref(false);
const formular = ref(null);
const kopiert = ref(false);
const einladenOeffnen = async () => {
    einladen.value = true;
    await nextTick();
    formular.value.querySelector('input').focus();
};
const einladenSchliessen = () => {
    einladen.value = false;
    einladung.reset();
    einladung.clearErrors();
};
const einladungSenden = () => einladung.post('/personen/einladungen', { ...behalten, onSuccess: () => { einladenSchliessen(); kopiert.value = false; } });
const kopieren = async (link) => {
    await navigator.clipboard.writeText(link);
    kopiert.value = true;
};
// Ohne https erlaubt der Browser kein Kopieren per Knopf, dann bleibt das markierte Feld
const kopierbar = !!navigator.clipboard;

// Gewählte Person oder Einladung und was damit geschehen soll
const gewaehlt = ref(null);
const rolle = ref('');
const oeffnen = (wer, was) => {
    gewaehlt.value = { ...wer, was };
    rolle.value = wer.rolle;
};
const danach = { ...behalten, onFinish: () => (gewaehlt.value = null) };
</script>

<template>
    <Head :title="$t('Haushalt und Personen')" />
    <div class="schmal">
        <Einstellungskopf />

        <section class="karte liste">
            <Zeile :titel="$t('Name des Haushalts')">
                {{ page.props.haushalt.name }}
                <template #formular="{ schliessen }">
                    <form class="stapel" @submit.prevent="nameSpeichern(schliessen)">
                        <Feld v-model="haushalt.name" :label="$t('Name des Haushalts')" required maxlength="100" :fehler="haushalt.errors.name" />
                        <div class="reihe">
                            <button class="knopf haupt" :disabled="haushalt.processing">{{ $t('Speichern') }}</button>
                            <button type="button" class="knopf" @click="nameAbbrechen(schliessen)">{{ $t('Abbrechen') }}</button>
                        </div>
                    </form>
                </template>
            </Zeile>
        </section>

        <section class="karte liste">
            <div class="listenkopf">
                <div>
                    <h2>{{ $t('Personen') }}</h2>
                    <p class="klein gedaempft">{{ $t('Verwalter sehen zusätzlich den Bereich „Verwaltung“.') }}</p>
                </div>
                <button v-if="!einladen" type="button" class="knopf haupt" @click="einladenOeffnen">{{ $t('Person einladen') }}</button>
            </div>
            <p v-if="page.props.errors.personen" class="fehler listenteil" role="alert">{{ page.props.errors.personen }}</p>

            <form v-if="einladen" ref="formular" class="einladen" @submit.prevent="einladungSenden">
                <div class="felder">
                    <Feld v-model="einladung.email" :label="$t('E-Mail-Adresse')" type="email" autocomplete="off" required :fehler="einladung.errors.email" />
                    <div class="feld">
                        <label for="rolle">{{ $t('Rolle') }}</label>
                        <select id="rolle" v-model="einladung.rolle"><option value="mitglied">{{ $t('Mitglied') }}</option><option value="verwalter">{{ $t('Verwalter') }}</option></select>
                    </div>
                </div>
                <p class="klein gedaempft">{{ mailAktiv ? $t('Die Einladung kommt per E-Mail. Du kannst den Link auch selbst weitergeben.') : $t('Es ist kein Mailserver eingestellt. Du bekommst einen Link, den du selbst weitergibst.') }}</p>
                <div class="reihe">
                    <button class="knopf haupt" :disabled="einladung.processing">{{ $t('Einladen') }}</button>
                    <button type="button" class="knopf" @click="einladenSchliessen">{{ $t('Abbrechen') }}</button>
                </div>
            </form>
            <div v-else-if="einladungslink" class="einladen">
                <Feld :model-value="einladungslink" :label="$t('Einladungslink')" readonly :hilfe="$t('Er wird nur jetzt angezeigt und gilt 7 Tage.')" @focus="$event.target.select()" />
                <div v-if="kopierbar"><button type="button" class="knopf" @click="kopieren(einladungslink)">{{ kopiert ? $t('Kopiert') : $t('Link kopieren') }}</button></div>
            </div>

            <div v-for="p in personen" :key="p.id" class="person">
                <div class="wer">
                    <div>{{ p.name }}<span v-if="p.ich" class="gedaempft"> {{ $t('(du)') }}</span></div>
                    <div class="klein gedaempft">{{ p.email }}</div>
                </div>
                <div v-if="!letzter(p)" class="reihe">
                    <span class="marke">{{ rollen[p.rolle] }}</span>
                    <div class="symbole">
                        <Symbolknopf name="bearbeiten" :label="$t('Rolle von :name ändern', { name: p.name })" aria-haspopup="dialog" @click="oeffnen(p, 'rolle')" />
                        <Symbolknopf name="loeschen" :label="$t(':name entfernen', { name: p.name })" aria-haspopup="dialog" @click="oeffnen(p, 'entfernen')" />
                    </div>
                </div>
                <span v-else class="marke">{{ rollen[p.rolle] }}</span>
            </div>
            <div v-for="e in einladungen" :key="`e${e.id}`" class="person">
                <div class="wer">
                    <div>{{ e.email }}</div>
                    <div class="klein gedaempft">{{ $t(e.abgelaufen ? 'Eingeladen als :rolle, abgelaufen am :tag' : 'Eingeladen als :rolle, gültig bis :tag', { rolle: rollen[e.rolle], tag: e.gueltigBis }) }}</div>
                </div>
                <Symbolknopf name="loeschen" :label="$t('Einladung für :email zurückziehen', { email: e.email })" aria-haspopup="dialog" @click="oeffnen(e, 'einladung')" />
            </div>
        </section>

        <Blatt v-if="gewaehlt?.was === 'rolle'" :titel="gewaehlt.name" @schliessen="gewaehlt = null">
            <form class="stapel" @submit.prevent="router.put(`/personen/${gewaehlt.id}`, { rolle }, danach)">
                <Feld v-model="rolle" :label="$t('Rolle')" :hilfe="$t('Verwalter sehen zusätzlich den Bereich „Verwaltung“.')"><option v-for="(text, wert) in rollen" :key="wert" :value="wert">{{ text }}</option></Feld>
                <div class="reihe blattfuss">
                    <button type="button" class="knopf" @click="gewaehlt = null">{{ $t('Abbrechen') }}</button>
                    <button class="knopf haupt">{{ $t('Speichern') }}</button>
                </div>
            </form>
        </Blatt>
        <Rueckfrage v-if="gewaehlt?.was === 'entfernen'" :titel="$t('Zugang entfernen?')" :knopf="$t('Zugang entfernen')" @ja="router.delete(`/personen/${gewaehlt.id}`, danach)" @schliessen="gewaehlt = null">{{ $t(':name kann sich danach nicht mehr bei diesem Haushalt anmelden.', { name: gewaehlt.name }) }}</Rueckfrage>
        <Rueckfrage v-if="gewaehlt?.was === 'einladung'" :titel="$t('Einladung zurückziehen?')" :knopf="$t('Zurückziehen')" @ja="router.delete(`/personen/einladungen/${gewaehlt.id}`, danach)" @schliessen="gewaehlt = null">{{ $t('Der Link für :email gilt danach nicht mehr.', { email: gewaehlt.email }) }}</Rueckfrage>
    </div>
</template>
