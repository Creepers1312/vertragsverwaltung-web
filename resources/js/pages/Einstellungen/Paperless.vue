<script setup>
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import Feld from '../../Komponenten/Feld.vue';
import Reiter from '../../Komponenten/Reiter.vue';
import Seitenkopf from '../../Komponenten/Seitenkopf.vue';
import Zeile from '../../Komponenten/Zeile.vue';

const props = defineProps({ adresse: String, bekannt: Boolean, verbunden: Boolean, fehler: String, typen: Array, tags: Array, auswahl: Object, arten: Array });
const page = usePage();
const behalten = { preserveScroll: true };
const verwalter = computed(() => page.props.haushalt.verwalter);

const ziel = useForm({ adresse: props.adresse ?? '', gleiches: true });
const zugang = useForm({ schluessel: '' });
const erkennung = useForm({ typen: [...props.auswahl.typen], tags: [...props.auswahl.tags], arten: { ...props.auswahl.arten } });

const abbrechen = (form, schliessen) => {
    form.reset();
    form.clearErrors();
    schliessen();
};
const adresseSpeichern = (schliessen) =>
    ziel.transform((d) => ({ ...d, gleiches: props.bekannt && d.gleiches })).put('/einstellungen/paperless/adresse', { ...behalten, onSuccess: () => { ziel.defaults({ adresse: props.adresse ?? '', gleiches: true }); abbrechen(ziel, schliessen); } });
const verbinden = (schliessen) => zugang.put('/einstellungen/paperless/zugang', { ...behalten, onSuccess: () => abbrechen(zugang, schliessen) });
const erkennungSpeichern = (schliessen) => erkennung.put('/einstellungen/paperless/erkennung', { ...behalten, onSuccess: () => { erkennung.defaults(); schliessen(); } });

const namen = (liste, nummern) => nummern.map((n) => liste.find((e) => e.id === n)?.name ?? `Nr. ${n}`);
const zeichen = computed(() => [...namen(props.typen, props.auswahl.typen), ...namen(props.tags, props.auswahl.tags)].join(', '));
const artenAnzahl = computed(() => Object.keys(props.auswahl.arten).length);
</script>

<template>
    <Head title="Paperless" />
    <div class="schmal">
        <Seitenkopf titel="Einstellungen"><template #unten><Reiter /></template></Seitenkopf>
        <p class="gedaempft">Mit Paperless-ngx verknüpfst du Verträge mit euren eingescannten Dokumenten. Neue Dokumente legt die Anwendung dort ab, vorhandene ändert oder löscht sie nicht.</p>
        <p v-if="fehler" class="fehler" role="alert">{{ fehler }}</p>

        <section class="karte liste">
            <Zeile titel="Adresse" hilfe="Gilt für den ganzen Haushalt.">
                {{ adresse || (verwalter ? 'Nicht eingerichtet' : 'Nicht eingerichtet. Das kann nur ein Verwalter tun.') }}
                <template v-if="verwalter" #formular="{ schliessen }">
                    <form class="stapel" @submit.prevent="adresseSpeichern(schliessen)">
                        <Feld v-model="ziel.adresse" label="Adresse von Paperless-ngx" inputmode="url" maxlength="200" autocomplete="off" placeholder="http://192.168.1.10:8000" hilfe="So, wie du Paperless im Browser öffnest. Leer lassen, um die Anbindung auszuschalten." :fehler="ziel.errors.adresse" />
                        <template v-if="bekannt">
                            <label class="haken"><input v-model="ziel.gleiches" type="checkbox" />Es bleibt dasselbe Paperless</label>
                            <p class="klein gedaempft">{{ ziel.gleiches ? 'Verknüpfungen bleiben erhalten. Bei einer neuen Adresse trägt jede Person ihren Schlüssel neu ein.' : 'Alle Verknüpfungen im Haushalt werden gelöst, auch an privaten Verträgen. Die Verträge selbst bleiben.' }}</p>
                        </template>
                        <div class="reihe">
                            <button class="knopf haupt" :disabled="ziel.processing">Speichern</button>
                            <button type="button" class="knopf" @click="abbrechen(ziel, schliessen)">Abbrechen</button>
                        </div>
                    </form>
                </template>
            </Zeile>
            <Zeile v-if="adresse" titel="Dein Zugang" hilfe="Du siehst nur Dokumente, die du auch in Paperless sehen darfst." :aendern="verbunden ? 'Ändern' : 'Verbinden'">
                {{ verbunden ? (fehler ? 'Gestört' : 'Verbunden') : 'Nicht verbunden' }}
                <template #formular="{ schliessen }">
                    <form class="stapel" @submit.prevent="verbinden(schliessen)">
                        <Feld v-model="zugang.schluessel" label="Dein Schlüssel" type="password" autocomplete="off" required maxlength="200" hilfe="In Paperless oben rechts auf dein Konto, dann „Mein Profil“, dort „API-Authentifizierungstoken“ kopieren." :fehler="zugang.errors.schluessel" />
                        <div class="reihe">
                            <button class="knopf haupt" :disabled="zugang.processing">Verbinden</button>
                            <button v-if="verbunden" type="button" class="knopf gefahr" @click="router.delete('/einstellungen/paperless/zugang', { ...behalten, onSuccess: () => abbrechen(zugang, schliessen) })">Zugang trennen</button>
                            <button type="button" class="knopf" @click="abbrechen(zugang, schliessen)">Abbrechen</button>
                        </div>
                        <p v-if="verbunden" class="klein gedaempft">Nach dem Trennen sehen die anderen die von dir verknüpften Dokumente nur noch, wenn sie in Paperless selbst Zugriff haben.</p>
                    </form>
                </template>
            </Zeile>
        </section>

        <section v-if="verwalter && verbunden && !fehler" class="karte liste">
            <Zeile titel="Woran erkennt man Verträge?" hilfe="Solche Dokumente erscheinen unter „Noch nicht zugeordnet“.">
                {{ zeichen || 'Noch nichts ausgewählt' }}
                <template #formular="{ schliessen }">
                    <form class="stapel" @submit.prevent="erkennungSpeichern(schliessen)">
                        <fieldset v-if="typen.length" class="haekchen">
                            <legend>Dokumenttypen</legend>
                            <label v-for="t in typen" :key="t.id" class="haken"><input v-model="erkennung.typen" type="checkbox" :value="t.id" />{{ t.name }}</label>
                        </fieldset>
                        <fieldset v-if="tags.length" class="haekchen">
                            <legend>Schlagwörter</legend>
                            <label v-for="t in tags" :key="t.id" class="haken"><input v-model="erkennung.tags" type="checkbox" :value="t.id" />{{ t.name }}</label>
                        </fieldset>
                        <p v-if="!typen.length && !tags.length" class="gedaempft">In Paperless gibt es noch keine Dokumenttypen oder Schlagwörter, die du sehen darfst.</p>
                        <p v-if="Object.keys(erkennung.errors).length" class="fehler">Diese Auswahl ist ungültig.</p>
                        <div class="reihe">
                            <button class="knopf haupt" :disabled="erkennung.processing">Speichern</button>
                            <button type="button" class="knopf" @click="abbrechen(erkennung, schliessen)">Abbrechen</button>
                        </div>
                    </form>
                </template>
            </Zeile>
            <Zeile v-if="tags.length" titel="Vertragsart aus Schlagwörtern" hilfe="Füllt die Art bei einem neuen Vertrag aus.">
                {{ artenAnzahl ? `${artenAnzahl} ${artenAnzahl === 1 ? 'Schlagwort' : 'Schlagwörter'} zugeordnet` : 'Keine Zuordnung' }}
                <template #formular="{ schliessen }">
                    <form class="stapel" @submit.prevent="erkennungSpeichern(schliessen)">
                        <div v-for="t in tags" :key="t.id" class="zuordnung">{{ t.name }}
                            <select v-model="erkennung.arten[t.id]" class="knopf" :aria-label="`Vertragsart für ${t.name}`"><option :value="undefined">Keine</option><option v-for="a in arten" :key="a.wert" :value="a.wert">{{ a.titel }}</option></select>
                        </div>
                        <div class="reihe">
                            <button class="knopf haupt" :disabled="erkennung.processing">Speichern</button>
                            <button type="button" class="knopf" @click="abbrechen(erkennung, schliessen)">Abbrechen</button>
                        </div>
                    </form>
                </template>
            </Zeile>
        </section>
    </div>
</template>
