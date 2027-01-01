<script setup>
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import { computed, nextTick, ref } from 'vue';
import Feld from '../../Komponenten/Feld.vue';
import Reiter from '../../Komponenten/Reiter.vue';
import Zeile from '../../Komponenten/Zeile.vue';

const props = defineProps({ personen: Array, einladungen: Array, einladungslink: String, mailAktiv: Boolean, sicherung: String });
const page = usePage();
const behalten = { preserveScroll: true };
const rollen = { verwalter: 'Verwalter', mitglied: 'Mitglied' };
const verwalter = computed(() => page.props.haushalt.verwalter);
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

const rolleAendern = (p, ereignis) => router.put(`/personen/${p.id}`, { rolle: ereignis.target.value }, { ...behalten, onError: () => (ereignis.target.value = p.rolle) });
// Entfernen braucht einen zweiten Klick
const zuEntfernen = ref(null);
const entfernen = (id) => router.delete(`/personen/${id}`, { ...behalten, onFinish: () => (zuEntfernen.value = null) });
</script>

<template>
    <Head title="Haushalt und Personen" />
    <div class="schmal">
        <h1>Einstellungen</h1>
        <Reiter />

        <section class="karte liste">
            <Zeile titel="Name des Haushalts">
                {{ page.props.haushalt.name }}
                <template v-if="verwalter" #formular="{ schliessen }">
                    <form class="stapel" @submit.prevent="nameSpeichern(schliessen)">
                        <Feld v-model="haushalt.name" label="Name des Haushalts" required maxlength="100" :fehler="haushalt.errors.name" />
                        <div class="reihe">
                            <button class="knopf haupt" :disabled="haushalt.processing">Speichern</button>
                            <button type="button" class="knopf" @click="nameAbbrechen(schliessen)">Abbrechen</button>
                        </div>
                    </form>
                </template>
            </Zeile>
            <Zeile v-if="sicherung" titel="Automatische Sicherung" hilfe="Täglich ab 3 Uhr, auf dem Server im Ordner für Sicherungen.">{{ sicherung }}</Zeile>
        </section>

        <section class="karte liste">
            <div class="listenkopf">
                <div>
                    <h2>Personen</h2>
                    <p class="klein gedaempft">Verwalter dürfen Personen einladen und den Haushalt ändern.</p>
                </div>
                <button v-if="verwalter && !einladen" type="button" class="knopf haupt" @click="einladenOeffnen">Person einladen</button>
            </div>
            <p v-if="page.props.errors.personen" class="fehler listenteil" role="alert">{{ page.props.errors.personen }}</p>

            <form v-if="einladen" ref="formular" class="einladen" @submit.prevent="einladungSenden">
                <div class="felder">
                    <Feld v-model="einladung.email" label="E-Mail-Adresse" type="email" autocomplete="off" required :fehler="einladung.errors.email" />
                    <div class="feld">
                        <label for="rolle">Rolle</label>
                        <select id="rolle" v-model="einladung.rolle"><option value="mitglied">Mitglied</option><option value="verwalter">Verwalter</option></select>
                    </div>
                </div>
                <p class="klein gedaempft">{{ mailAktiv ? 'Die Einladung kommt per E-Mail. Du kannst den Link auch selbst weitergeben.' : 'Es ist kein Mailserver eingestellt. Du bekommst einen Link, den du selbst weitergibst.' }}</p>
                <div class="reihe">
                    <button class="knopf haupt" :disabled="einladung.processing">Einladen</button>
                    <button type="button" class="knopf" @click="einladenSchliessen">Abbrechen</button>
                </div>
            </form>
            <div v-else-if="einladungslink" class="einladen">
                <Feld :model-value="einladungslink" label="Einladungslink" readonly hilfe="Er wird nur jetzt angezeigt und gilt 7 Tage." @focus="$event.target.select()" />
                <div v-if="kopierbar"><button type="button" class="knopf" @click="kopieren(einladungslink)">{{ kopiert ? 'Kopiert' : 'Link kopieren' }}</button></div>
            </div>

            <div v-for="p in personen" :key="p.id" class="person">
                <div class="wer">
                    <div>{{ p.name }}<span v-if="p.ich" class="gedaempft"> (du)</span></div>
                    <div v-if="p.email" class="klein gedaempft">{{ p.email }}</div>
                </div>
                <div v-if="zuEntfernen === p.id" class="reihe">
                    <button type="button" class="knopf gefahr" @click="entfernen(p.id)">Zugang wirklich entfernen</button>
                    <button type="button" class="knopf" @click="zuEntfernen = null">Abbrechen</button>
                </div>
                <div v-else-if="verwalter && !letzter(p)" class="reihe">
                    <select class="knopf" :value="p.rolle" :aria-label="`Rolle von ${p.name}`" @change="rolleAendern(p, $event)"><option value="mitglied">Mitglied</option><option value="verwalter">Verwalter</option></select>
                    <button type="button" class="knopf" :aria-label="`${p.name} entfernen`" @click="zuEntfernen = p.id">Entfernen</button>
                </div>
                <span v-else class="marke">{{ rollen[p.rolle] }}</span>
            </div>
            <div v-for="e in einladungen" :key="`e${e.id}`" class="person">
                <div class="wer">
                    <div>{{ e.email }}</div>
                    <div class="klein gedaempft">Eingeladen als {{ rollen[e.rolle] }}, {{ e.abgelaufen ? 'abgelaufen am' : 'gültig bis' }} {{ e.gueltigBis }}</div>
                </div>
                <button type="button" class="knopf" :aria-label="`Einladung für ${e.email} zurückziehen`" @click="router.delete(`/personen/einladungen/${e.id}`, behalten)">Zurückziehen</button>
            </div>
        </section>
    </div>
</template>
