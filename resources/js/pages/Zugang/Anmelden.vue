<script setup>
import { Head, Link, useForm } from '@inertiajs/vue3';
import Feld from '../../Komponenten/Feld.vue';

const form = useForm({ email: '', password: '', merken: false });
const senden = () => form.post('/anmelden', { onFinish: () => form.reset('password') });
</script>

<template>
    <Head :title="$t('Anmelden')" />
    <h1>{{ $t('Anmelden') }}</h1>
    <form class="stapel" @submit.prevent="senden">
        <Feld v-model="form.email" :label="$t('E-Mail-Adresse')" type="email" autocomplete="username" required autofocus :fehler="form.errors.email" />
        <Feld v-model="form.password" :label="$t('Passwort')" type="password" autocomplete="current-password" required :fehler="form.errors.password" />
        <label class="haken"><input v-model="form.merken" type="checkbox" />{{ $t('Auf diesem Gerät angemeldet bleiben') }}</label>
        <button class="knopf haupt" :disabled="form.processing">{{ $t('Anmelden') }}</button>
    </form>
    <Link href="/passwort-vergessen" class="klein">{{ $t('Passwort vergessen?') }}</Link>
</template>
