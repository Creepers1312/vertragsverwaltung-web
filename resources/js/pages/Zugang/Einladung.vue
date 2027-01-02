<script setup>
import { Head, Link, useForm } from '@inertiajs/vue3';
import Feld from '../../Komponenten/Feld.vue';

const props = defineProps({ token: String, email: String, haushaltName: String, kontoVorhanden: Boolean });
const form = useForm({ name: '', password: '', password_confirmation: '' });
const senden = () => form.post(`/einladung/${props.token}`, { onError: () => form.reset('password', 'password_confirmation') });
</script>

<template>
    <Head :title="$t('Einladung')" />
    <template v-if="token">
        <h1>{{ $t('Willkommen bei „:haushaltname“', { haushaltname: haushaltName }) }}</h1>
        <p class="gedaempft">{{ kontoVorhanden ? $t('Du hast schon ein Konto. Bestätige den Beitritt mit deinem Passwort.') : $t('Lege deinen Namen und ein Passwort fest.') }}</p>
        <form class="stapel" @submit.prevent="senden">
            <Feld :model-value="email" :label="$t('E-Mail-Adresse')" type="email" autocomplete="username" readonly />
            <Feld v-if="!kontoVorhanden" v-model="form.name" :label="$t('Dein Name')" autocomplete="name" required maxlength="100" :fehler="form.errors.name" />
            <Feld v-model="form.password" :label="$t('Passwort')" type="password" :autocomplete="kontoVorhanden ? 'current-password' : 'new-password'" required :hilfe="kontoVorhanden ? undefined : $t('Mindestens 10 Zeichen')" :fehler="form.errors.password" />
            <Feld v-if="!kontoVorhanden" v-model="form.password_confirmation" :label="$t('Passwort wiederholen')" type="password" autocomplete="new-password" required />
            <button class="knopf haupt" :disabled="form.processing">{{ kontoVorhanden ? $t('Beitreten') : $t('Zugang einrichten') }}</button>
        </form>
    </template>
    <template v-else>
        <h1>{{ $t('Diese Einladung gilt nicht mehr') }}</h1>
        <p>{{ $t('Der Link ist abgelaufen, wurde zurückgezogen oder schon benutzt. Bitte lass dir eine neue Einladung schicken.') }}</p>
        <Link href="/anmelden" class="knopf">{{ $t('Zur Anmeldung') }}</Link>
    </template>
</template>
