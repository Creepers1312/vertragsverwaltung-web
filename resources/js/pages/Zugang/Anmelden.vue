<script setup>
import { Head, Link, useForm } from '@inertiajs/vue3';
import Feld from '../../Komponenten/Feld.vue';

const form = useForm({ email: '', password: '', merken: false });
const senden = () => form.post('/anmelden', { onFinish: () => form.reset('password') });
</script>

<template>
    <Head title="Anmelden" />
    <h1>Anmelden</h1>
    <form class="stapel" @submit.prevent="senden">
        <Feld v-model="form.email" label="E-Mail-Adresse" type="email" autocomplete="username" required autofocus :fehler="form.errors.email" />
        <Feld v-model="form.password" label="Passwort" type="password" autocomplete="current-password" required :fehler="form.errors.password" />
        <label class="haken"><input v-model="form.merken" type="checkbox" />Auf diesem Gerät angemeldet bleiben</label>
        <button class="knopf haupt" :disabled="form.processing">Anmelden</button>
    </form>
    <Link href="/passwort-vergessen" class="klein">Passwort vergessen?</Link>
</template>
