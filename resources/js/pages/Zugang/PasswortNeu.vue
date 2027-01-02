<script setup>
import { Head, Link, useForm } from '@inertiajs/vue3';
import Feld from '../../Komponenten/Feld.vue';

const props = defineProps({ token: String, email: String });
const form = useForm({ token: props.token, email: props.email, password: '', password_confirmation: '' });
</script>

<template>
    <Head :title="$t('Neues Passwort')" />
    <h1>{{ $t('Neues Passwort festlegen') }}</h1>
    <form class="stapel" @submit.prevent="form.post('/passwort-neu')">
        <Feld v-model="form.email" :label="$t('E-Mail-Adresse')" type="email" autocomplete="username" readonly :fehler="form.errors.email" />
        <Feld v-model="form.password" :label="$t('Neues Passwort')" type="password" autocomplete="new-password" required :hilfe="$t('Mindestens 10 Zeichen')" :fehler="form.errors.password" />
        <Feld v-model="form.password_confirmation" :label="$t('Neues Passwort wiederholen')" type="password" autocomplete="new-password" required />
        <button class="knopf haupt" :disabled="form.processing">{{ $t('Passwort speichern') }}</button>
    </form>
    <Link href="/passwort-vergessen" class="klein">{{ $t('Neuen Link anfordern') }}</Link>
</template>
