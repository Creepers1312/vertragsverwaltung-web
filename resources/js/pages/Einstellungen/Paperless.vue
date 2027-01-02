<script setup>
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import Einstellungskopf from '../../Komponenten/Einstellungskopf.vue';
import Feld from '../../Komponenten/Feld.vue';
import Zeile from '../../Komponenten/Zeile.vue';

defineProps({ verbunden: Boolean, fehler: String });
const page = usePage();
const behalten = { preserveScroll: true };
const zugang = useForm({ schluessel: '' });

const abbrechen = (form, schliessen) => {
    form.reset();
    form.clearErrors();
    schliessen();
};
const verbinden = (schliessen) => zugang.put('/einstellungen/paperless/zugang', { ...behalten, onSuccess: () => abbrechen(zugang, schliessen) });
</script>

<template>
    <Head :title="$t('Paperless-Zugang')" />
    <div class="schmal">
        <Einstellungskopf />
        <template v-if="page.props.haushalt.paperless">
            <p class="gedaempft">{{ $t('Mit deinem Zugang zu Paperless-ngx verknüpfst du Verträge mit eingescannten Dokumenten und legst neue dort ab.') }}</p>
            <p v-if="fehler" class="fehler" role="alert">{{ fehler }}</p>
            <section class="karte liste">
                <Zeile :titel="$t('Dein Zugang')" :hilfe="$t('Du siehst nur Dokumente, die du auch in Paperless sehen darfst.')" :aendern="verbunden ? $t('Ändern') : $t('Verbinden')">
                    {{ verbunden ? (fehler ? $t('Gestört') : $t('Verbunden')) : $t('Nicht verbunden') }}
                    <template #formular="{ schliessen }">
                        <form class="stapel" @submit.prevent="verbinden(schliessen)">
                            <Feld v-model="zugang.schluessel" :label="$t('Dein Schlüssel')" type="password" autocomplete="off" required maxlength="200" :hilfe="$t('In Paperless oben rechts auf dein Konto, dann „Mein Profil“, dort „API-Authentifizierungstoken“ kopieren.')" :fehler="zugang.errors.schluessel" />
                            <div class="reihe">
                                <button class="knopf haupt" :disabled="zugang.processing">{{ $t('Verbinden') }}</button>
                                <button v-if="verbunden" type="button" class="knopf gefahr" @click="router.delete('/einstellungen/paperless/zugang', { ...behalten, onSuccess: () => abbrechen(zugang, schliessen) })">{{ $t('Zugang trennen') }}</button>
                                <button type="button" class="knopf" @click="abbrechen(zugang, schliessen)">{{ $t('Abbrechen') }}</button>
                            </div>
                            <p v-if="verbunden" class="klein gedaempft">{{ $t('Nach dem Trennen sehen die anderen die von dir verknüpften Dokumente nur noch, wenn sie in Paperless selbst Zugriff haben.') }}</p>
                        </form>
                    </template>
                </Zeile>
            </section>
        </template>
        <section v-else class="karte">
            <p>{{ page.props.haushalt.verwalter ? $t('Paperless ist für euren Haushalt nicht eingerichtet.') : $t('Paperless ist für euren Haushalt nicht eingerichtet. Das kann nur ein Verwalter tun.') }}</p>
            <div v-if="page.props.haushalt.verwalter"><Link href="/einstellungen/paperless/anbindung" class="knopf haupt">{{ $t('Paperless einrichten') }}</Link></div>
        </section>
    </div>
</template>
